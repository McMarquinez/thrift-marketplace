@extends(backpack_view('blank'))

@php
    use App\Support\Store;
    $money = fn ($v) => Store::money((float) $v);
    $oldIds = array_map('intval', (array) old('product_ids', $preselected));
@endphp

@section('header')
    <section class="dash-head">
        <div>
            <h1 class="dash-title">Send drop alert</h1>
            <p class="dash-sub">Tell everyone who tapped "Notify me" that new finds are live.</p>
        </div>
        <div class="dash-actions">
            <a href="{{ backpack_url('drop-subscriber') }}" class="btn btn-outline-secondary"><i class="la la-users me-1"></i> Subscribers</a>
        </div>
    </section>
@endsection

@section('content')
<div class="row g-3 drop-alert-page">
    <div class="col-lg-8">
        <form method="POST" action="{{ backpack_url('drop-alert') }}" class="card" id="dropAlertForm"
              data-confirm-title="Send drop alert?"
              data-confirm="This emails {{ $subscriberCount }} {{ $subscriberCount === 1 ? 'subscriber' : 'subscribers' }} now. It can't be unsent."
              data-confirm-ok="Send now"
              data-confirm-tone="primary">
            @csrf
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <div class="mb-3">
                    <label class="form-label" for="daSubject">Email subject</label>
                    <input id="daSubject" name="subject" class="form-control" maxlength="150" required value="{{ old('subject', $defaultSubject) }}">
                </div>

                <div class="mb-3">
                    <label class="form-label" for="daMessage">Message <span class="text-muted">(optional)</span></label>
                    <textarea id="daMessage" name="message" class="form-control" rows="3" maxlength="2000"
                              placeholder="e.g. 14 new finds: skincare, gadgets and a few kids' items. Most are one of one.">{{ old('message') }}</textarea>
                </div>

                <label class="form-label">Items to feature <span class="text-muted">(up to 12; newest are ticked)</span></label>
                @if ($products->isEmpty())
                    <p class="text-muted">No items for sale right now. Publish some products first, or send the alert without items.</p>
                @else
                    <div class="da-grid">
                        @foreach ($products as $product)
                            <label class="da-item">
                                <input type="checkbox" name="product_ids[]" value="{{ $product->id }}"
                                       data-name="{{ $product->name }}"
                                       data-price="{{ $money($product->price) }}"
                                       data-retail="{{ $product->retailPrice() !== null ? $money($product->retailPrice()) : '' }}"
                                       data-url="{{ route('storefront.product', $product) }}"
                                       @checked(in_array($product->id, $oldIds, true))>
                                @if ($product->coverImageUrl())
                                    <img src="{{ $product->coverImageUrl() }}" alt="" loading="lazy">
                                @else
                                    <span class="da-noimg"><i class="la la-camera"></i></span>
                                @endif
                                <span class="da-name">{{ $product->name }}</span>
                                <span class="da-price">{{ $money($product->price) }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="card-footer d-flex align-items-center gap-2">
                <button type="submit" class="btn btn-primary" @disabled($subscriberCount === 0)>
                    <i class="la la-paper-plane me-1"></i> Email {{ $subscriberCount }} {{ $subscriberCount === 1 ? 'subscriber' : 'subscribers' }}
                </button>
                <span class="text-muted small">Emails go out in the background within a few minutes.</span>
            </div>
        </form>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <div class="da-stat">
                    <span class="da-stat-num">{{ $subscriberCount }}</span>
                    <span>{{ $subscriberCount === 1 ? 'person' : 'people' }} waiting for the next drop</span>
                </div>
                <p class="text-muted small mb-0 mt-2">{{ $phoneCount }} also left a mobile number for Viber. <a href="{{ backpack_url('drop-subscriber/export') }}">Download the list</a>.</p>
                @unless ($mailReady)
                    <div class="alert alert-warning mt-3 mb-0 small">
                        <strong>Email isn't set up yet.</strong> Alerts are only written to the log file until you add an email service
                        (the <code>MAIL_</code> settings in <code>.env</code>).
                    </div>
                @endunless
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <label class="form-label" for="daSocial">Post it in your groups too</label>
                <p class="text-muted small">Ready to paste into Viber, Messenger or the subdivision Facebook group. Updates as you tick items.</p>
                <textarea id="daSocial" class="form-control" rows="9" readonly></textarea>
                <button type="button" class="btn btn-outline-secondary btn-sm mt-2" id="daCopy"><i class="la la-copy me-1"></i> Copy text</button>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <p class="form-label mb-2">Sent alerts</p>
                @forelse ($history as $alert)
                    <div class="da-history {{ (string) request('sent') === (string) $alert->id ? 'is-new' : '' }}">
                        <strong>{{ $alert->subject }}</strong>
                        <span class="text-muted small">
                            {{ $alert->created_at->format('M j, g:i A') }} · {{ $alert->recipients }} {{ $alert->recipients === 1 ? 'person' : 'people' }} · {{ count($alert->product_ids ?? []) }} items
                            @if ($alert->sender) · {{ $alert->sender->name }} @endif
                        </span>
                    </div>
                @empty
                    <p class="text-muted small mb-0">No alerts sent yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<script>
    (function () {
        const form = document.getElementById('dropAlertForm');
        const out = document.getElementById('daSocial');
        const copy = document.getElementById('daCopy');
        const shopUrl = @json(route('storefront.home').'#shop');
        if (!form || !out) return;

        const build = () => {
            const message = form.querySelector('[name="message"]').value.trim();
            const lines = ['🔥 New drop is live on ' + @json(Store::name()) + '!'];
            if (message) lines.push('', message);
            const picked = Array.from(form.querySelectorAll('input[name="product_ids[]"]:checked'));
            if (picked.length) {
                lines.push('');
                picked.forEach((box) => {
                    const retail = box.dataset.retail ? ' (retail ' + box.dataset.retail + ')' : '';
                    lines.push('• ' + box.dataset.name + ': ' + box.dataset.price + retail);
                });
            }
            lines.push('', 'Most are one of one. First to check out gets it.', shopUrl);
            out.value = lines.join('\n');
        };

        form.addEventListener('input', build);
        form.addEventListener('change', build);
        build();

        copy?.addEventListener('click', async () => {
            out.select();
            try {
                await navigator.clipboard.writeText(out.value);
            } catch {
                document.execCommand('copy');
            }
            copy.innerHTML = '<i class="la la-check me-1"></i> Copied';
            setTimeout(() => { copy.innerHTML = '<i class="la la-copy me-1"></i> Copy text'; }, 1800);
        });
    })();
</script>
@endpush
