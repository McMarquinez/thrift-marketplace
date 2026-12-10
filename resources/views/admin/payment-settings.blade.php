@extends(backpack_view('blank'))

@section('header')
    <section class="dash-head">
        <div>
            <h1 class="dash-title">Payment settings</h1>
            <p class="dash-sub">The GCash details customers see at checkout. Local delivery and pickup can also pay cash.</p>
        </div>
        <div class="dash-actions">
            <a href="{{ route('admin.process-orders', ['stage' => 'payment']) }}" class="btn btn-outline-secondary"><i class="la la-tasks me-1"></i> Check payments</a>
        </div>
    </section>
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('admin.payment-settings.update') }}" enctype="multipart/form-data" class="card">
            @csrf
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <h3 class="card-title mb-1">GCash QR code</h3>
                <p class="text-muted small mb-3">Customers scan this to pay. Shipped orders must pay by GCash; local delivery and pickup may choose cash.</p>

                <div class="pay-qr-admin mb-3">
                    @if ($qrUrl)
                        <img src="{{ $qrUrl }}" alt="Current GCash QR code">
                        <label class="form-check mt-2 mb-0">
                            <input type="checkbox" class="form-check-input" name="remove_qr" value="1">
                            <span class="form-check-label text-danger">Remove this QR code</span>
                        </label>
                    @else
                        <div class="pay-qr-empty"><i class="la la-qrcode"></i><span>No QR code yet</span></div>
                    @endif
                </div>

                <div class="mb-4">
                    <label class="form-label" for="psQr">{{ $qrUrl ? 'Replace QR image' : 'Upload GCash QR image' }}</label>
                    <input id="psQr" type="file" name="gcash_qr" class="form-control" accept="image/png,image/jpeg,image/webp">
                    <div class="form-hint">In GCash: QR → Receive via QR → Save/Download, then upload that image. PNG, JPG or WebP, up to 4 MB.</div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="psNumber">GCash number</label>
                        <input id="psNumber" name="gcash_number" class="form-control" maxlength="50" inputmode="tel" placeholder="09XX XXX XXXX" value="{{ old('gcash_number', $gcashNumber) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="psName">Account name</label>
                        <input id="psName" name="gcash_account_name" class="form-control" maxlength="100" placeholder="e.g. Juan D." value="{{ old('gcash_account_name', $gcashAccountName) }}">
                    </div>
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-success"><i class="la la-save me-1"></i> Save payment settings</button>
            </div>
        </form>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body small">
                <h3 class="card-title">How payments work</h3>
                <ul class="mb-0 ps-3">
                    <li class="mb-2"><strong>Cash (local delivery / pickup):</strong> the order goes straight to <em>To pack</em>. Marking it delivered or picked up records the cash as received.</li>
                    <li class="mb-2"><strong>GCash:</strong> the customer scans the QR, then uploads a screenshot with the amount, date and reference number.</li>
                    <li>Check the screenshot against your GCash app in <em>Process orders → Check payment</em>, then mark it paid.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection

@push('after_styles')
    <style>
        .pay-qr-admin img { width: 200px; height: 200px; object-fit: contain; border: 1px solid var(--tblr-border-color, #e6e7e9); border-radius: 8px; background: #fff; padding: 6px; display: block; }
        .pay-qr-empty { width: 200px; height: 200px; border: 2px dashed var(--tblr-border-color, #d0d4da); border-radius: 8px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; color: var(--tblr-secondary, #667085); }
        .pay-qr-empty i { font-size: 48px; }
    </style>
@endpush
