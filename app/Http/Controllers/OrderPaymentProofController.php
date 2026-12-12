<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * After checkout: what to do next, and for GCash orders the form to upload a
 * screenshot of the payment so the shop can check it against their GCash.
 */
class OrderPaymentProofController extends Controller
{
    public function show(Request $request, InventoryService $inventory): View
    {
        // Close unpaid orders whose payment window passed, even if the scheduler isn't running.
        $inventory->expirePendingOrders();

        $orderNumber = (string) $request->query('order_number', '');

        $order = $orderNumber === '' ? null : Order::query()
            ->with(['items', 'shipment', 'payments' => fn ($q) => $q->latest('id')])
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->first();

        return view('storefront.order-confirmation', [
            'order' => $order,
            'payment' => $order?->payments->first(),
        ]);
    }

    public function store(Request $request, string $orderNumber): RedirectResponse
    {
        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $back = redirect()->route('storefront.confirmation', ['order_number' => $order->order_number]);

        if ($order->payment_method !== Order::PAYMENT_GCASH || $order->status !== Order::STATUS_PENDING_PAYMENT) {
            return $back->with('proof_error', 'This order is no longer waiting for a GCash payment.');
        }

        if ($order->expires_at !== null && $order->expires_at->isPast()) {
            return $back->with('proof_error', 'The payment window for this order has passed, so the items were released. If you already paid, please contact us with your GCash reference number.');
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference_number' => ['nullable', 'string', 'max:50'],
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], [
            'paid_on.before_or_equal' => 'The date paid can\'t be in the future.',
            'proof.required' => 'Please attach a screenshot of your GCash payment.',
            'proof.image' => 'The proof must be an image (a screenshot from GCash).',
            'proof.max' => 'The screenshot must be 8 MB or smaller.',
        ]);

        // Private disk: only admins can open it (see Admin\PaymentSettingsController@proof).
        $path = $request->file('proof')->store('payment-proofs/'.$order->order_number, 'local');

        $oldPath = DB::transaction(function () use ($order, $data, $path) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $payment = $locked->payments()->latest('id')->first()
                ?? $locked->payments()->create([
                    'method' => Order::PAYMENT_GCASH,
                    'amount' => (float) $locked->total,
                    'status' => Payment::STATUS_PENDING,
                    'metadata' => ['source' => 'payment_proof'],
                ]);

            $oldPath = $payment->proof_path;

            $payment->update([
                'reference_number' => filled($data['reference_number'] ?? null)
                    ? preg_replace('/\s+/', '', (string) $data['reference_number'])
                    : null,
                'provider' => 'gcash_manual',
                'proof_path' => $path,
                'proof_amount' => round((float) $data['amount'], 2),
                'proof_paid_on' => $data['paid_on'],
                'proof_submitted_at' => now(),
            ]);

            // Keep holding the items while the shop checks the payment.
            $locked->update(['expires_at' => null]);

            return $oldPath;
        });

        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        return $back->with('proof_sent', true);
    }
}
