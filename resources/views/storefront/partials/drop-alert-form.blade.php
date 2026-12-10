{{--
    "Notify me for the next drop" sign-up.
    Params: $source (home|sold|reserved|account), $productId (optional), $compact (bool).
    Works without JavaScript (posts and comes back with a message); app.js sends it in the background.
--}}
@php
    $compact = $compact ?? false;
    $formId = 'dropAlert'.\Illuminate\Support\Str::random(6);
@endphp
<form method="POST" action="{{ route('drop-alerts.store') }}" class="drop-form {{ $compact ? 'drop-form-compact' : '' }}" data-drop-alert-form novalidate>
    @csrf
    <input type="hidden" name="source" value="{{ $source ?? 'home' }}">
    @if (! empty($productId))
        <input type="hidden" name="product_id" value="{{ $productId }}">
    @endif
    {{-- Honeypot: hidden from people, bots fill it in. --}}
    <label class="hp-field" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>

    <div class="drop-form-fields">
        <label class="drop-field" for="{{ $formId }}Email">
            <span class="sr-only">Email</span>
            <input id="{{ $formId }}Email" type="email" name="email" required maxlength="255" autocomplete="email"
                   placeholder="Your email" value="{{ old('email', auth()->user()?->email) }}">
        </label>
        <button type="submit" class="btn btn-primary">Notify me</button>
    </div>
    <p class="drop-form-status" role="status" aria-live="polite">
        @if (session('drop_alert_status'))
            {{ session('drop_alert_status') }}
        @endif
    </p>
    @error('email')
        <p class="drop-form-error">{{ $message }}</p>
    @enderror
    <p class="drop-form-fine">One email per drop, nothing else. Unsubscribe anytime. See our <a href="{{ route('storefront.privacy') }}">Privacy Policy</a>.</p>
</form>
