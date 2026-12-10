<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Setting;
use App\Support\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GCash details customers see at checkout: number, account name and QR image.
 */
class PaymentSettingsController extends Controller
{
    private const QR_DIR = 'payments';

    public function edit(): View
    {
        return view('admin.payment-settings', [
            'title' => 'Payment settings',
            'breadcrumbs' => [
                trans('backpack::crud.admin') => backpack_url('dashboard'),
                'Payment settings' => false,
            ],
            'gcashNumber' => (string) Store::setting('gcash_number', ''),
            'gcashAccountName' => (string) Store::setting('gcash_account_name', ''),
            'qrUrl' => Store::gcashQrUrl(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gcash_number' => ['nullable', 'string', 'max:50'],
            'gcash_account_name' => ['nullable', 'string', 'max:100'],
            'gcash_qr' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_qr' => ['sometimes', 'boolean'],
        ], [
            'gcash_qr.image' => 'The QR code must be an image (PNG, JPG or WebP).',
            'gcash_qr.max' => 'The QR image must be 4 MB or smaller.',
        ]);

        $this->put('gcash_number', trim((string) ($data['gcash_number'] ?? '')), 'GCash number customers send payment to.');
        $this->put('gcash_account_name', trim((string) ($data['gcash_account_name'] ?? '')), 'Name on the GCash account.');

        $oldPath = (string) Store::setting('gcash_qr_path', '');

        if ($request->hasFile('gcash_qr')) {
            $path = $request->file('gcash_qr')->store(self::QR_DIR, 'public');
            $this->put('gcash_qr_path', $path, 'GCash QR image shown at checkout (uploaded in Payment settings).');
            $this->deleteQr($oldPath);
        } elseif ($request->boolean('remove_qr')) {
            $this->put('gcash_qr_path', '', 'GCash QR image shown at checkout (uploaded in Payment settings).');
            $this->put('gcash_qr_url', '', 'Link to a GCash QR image (used only when no QR is uploaded).');
            $this->deleteQr($oldPath);
        }

        Store::flush();
        Alert::success('Payment settings saved.')->flash();

        return redirect()->route('admin.payment-settings');
    }

    /** The screenshot a customer uploaded as proof of a GCash payment (admins only). */
    public function proof(int $id): StreamedResponse
    {
        $payment = Payment::query()->findOrFail($id);
        abort_if(! $payment->proof_path || ! Storage::disk('local')->exists($payment->proof_path), 404);

        return Storage::disk('local')->response($payment->proof_path);
    }

    private function put(string $key, string $value, string $description): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => 'string', 'description' => $description],
        );
    }

    private function deleteQr(string $path): void
    {
        if ($path !== '' && str_starts_with($path, self::QR_DIR.'/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
