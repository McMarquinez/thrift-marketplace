<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\InventoryService;
use App\Services\OrderWorkflow;
use App\Services\OrderWorkflowException;
use App\Support\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "My orders": every order the signed-in customer placed, newest first, so
 * nobody has to remember an order number.
 */
class MyOrdersController extends Controller
{
    public function index(Request $request, InventoryService $inventory): View
    {
        // Close unpaid orders whose payment window passed, even if the scheduler isn't running.
        $inventory->expirePendingOrders();

        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with(['items:id,order_id,product_name,quantity', 'shipment', 'payments' => fn ($q) => $q->latest('id')])
            ->latest('id')
            ->paginate(10);

        return view('storefront.my-orders', ['orders' => $orders]);
    }

    /** The customer cancels their own order, with a reason. */
    public function cancel(Request $request, string $orderNumber, OrderWorkflow $workflow): RedirectResponse
    {
        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Order::CUSTOMER_CANCEL_REASONS))],
            'details' => ['nullable', 'string', 'max:400', Rule::requiredIf($request->input('reason') === 'other')],
        ], [
            'reason.required' => 'Please tell us why you are cancelling.',
            'reason.in' => 'Please pick a reason from the list.',
            'details.required' => 'Please tell us a little about why you are cancelling.',
        ]);

        $reason = Order::CUSTOMER_CANCEL_REASONS[$data['reason']];
        if (filled($data['details'] ?? null)) {
            $reason .= ' — '.trim((string) $data['details']);
        }

        $back = redirect()->to($request->input('back') === 'confirmation'
            ? route('storefront.confirmation', ['order_number' => $order->order_number])
            : route('storefront.my-orders'));

        try {
            $workflow->cancelByCustomer($order, $reason);
        } catch (OrderWorkflowException $exception) {
            return $back->with('order_error', $exception->getMessage());
        }

        return $back->with('order_notice', "Order {$order->order_number} was cancelled. Your items went back on sale, and any points you used were returned.");
    }

    /**
     * Where the order is, in the customer's words, with a tone for the pill.
     *
     * @return array{label: string, tone: string}
     */
    public static function statusFor(Order $order): array
    {
        $pickup = $order->delivery_method === Store::DELIVERY_PICKUP;
        $courier = $order->delivery_method === Store::DELIVERY_SHIPPING;

        return match ($order->status) {
            Order::STATUS_PENDING_PAYMENT => match (true) {
                $order->payments->first()?->proof_submitted_at !== null => ['label' => 'Checking your payment', 'tone' => 'is-wait'],
                $order->expires_at !== null && $order->expires_at->isPast() => ['label' => 'Payment window passed', 'tone' => 'is-bad'],
                default => ['label' => 'Waiting for payment', 'tone' => 'is-wait'],
            },
            Order::STATUS_PAID, Order::STATUS_PROCESSING => ['label' => 'Preparing', 'tone' => 'is-good'],
            Order::STATUS_PACKED => ['label' => 'Packed', 'tone' => 'is-good'],
            Order::STATUS_SHIPPED => ['label' => $pickup ? 'Ready for pickup' : ($courier ? 'Shipped' : 'Out for delivery'), 'tone' => 'is-good'],
            Order::STATUS_COMPLETED => ['label' => $pickup ? 'Picked up' : 'Delivered', 'tone' => 'is-good'],
            Order::STATUS_CANCELLED => ['label' => 'Cancelled', 'tone' => 'is-bad'],
            Order::STATUS_EXPIRED => ['label' => 'Closed · not paid', 'tone' => 'is-bad'],
            default => ['label' => ucfirst(str_replace('_', ' ', (string) $order->status)), 'tone' => 'is-wait'],
        };
    }

    /** Why a closed order was closed, in the customer's words, or null. */
    public static function closedNote(Order $order): ?string
    {
        if ($order->status === Order::STATUS_EXPIRED) {
            return 'Closed because we didn\'t receive payment before '
                .($order->expires_at ? $order->expires_at->format('M j, g:i A') : 'the payment window ended')
                .'. The items went back on sale and you weren\'t charged.';
        }

        if ($order->status === Order::STATUS_CANCELLED) {
            return match ($order->cancelled_by) {
                Order::CANCELLED_BY_CUSTOMER => 'You cancelled this order'.($order->cancel_reason ? ': '.$order->cancel_reason : '').'.',
                default => 'This order was cancelled by the shop. If you have questions, please contact us.',
            };
        }

        return null;
    }

    /** A GCash order the customer can still pay for and send proof of. */
    public static function needsPayment(Order $order): bool
    {
        return $order->status === Order::STATUS_PENDING_PAYMENT
            && $order->payment_method !== Order::PAYMENT_COD
            && $order->payments->first()?->proof_submitted_at === null
            && ($order->expires_at === null || $order->expires_at->isFuture());
    }
}
