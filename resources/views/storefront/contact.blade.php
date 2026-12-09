<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Contact us'])
</head>
<body class="storefront-body">
<div id="contactPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <div class="page-head">
                <h1 class="page-title">Contact us</h1>
                <p class="section-sub">Questions about an order, a product or delivery? Send us a message and we'll get back to you by email.</p>
            </div>

            <div class="contact-layout">
                <article class="card">
                    <h2 class="card-title">Send us a message</h2>

                    @if (session('contact_sent'))
                        <div class="form-status success" role="status">
                            Thanks! Your message is in. We usually reply within a day.
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="form-status error" role="alert">
                            {{ $errors->count() === 1 && $errors->has('message') ? $errors->first('message') : 'Please check the highlighted fields.' }}
                        </div>
                    @endif

                    @php($limitReached = $remaining === 0)

                    <p class="contact-sender muted small">
                        Sending as <strong>{{ $user->name }}</strong> ({{ $user->email }}). We'll reply to this email.
                        @if ($remaining !== null && ! $limitReached)
                            <br>You can send {{ $remaining }} more {{ $remaining === 1 ? 'message' : 'messages' }} today.
                        @endif
                    </p>

                    @if ($limitReached)
                        <div class="form-status contact-limit" role="status">
                            You've sent {{ $limit }} {{ $limit === 1 ? 'message' : 'messages' }} in the last 24 hours, the most we accept per day.
                            @if ($nextSlotAt)
                                You can send another {{ $nextSlotAt }}.
                            @endif
                            We'll reply to the ones you sent by email.
                        </div>
                    @endif

                    <form method="POST" action="{{ route('storefront.contact.store') }}" class="form-grid contact-form" novalidate>
                        @csrf
                        <fieldset class="contact-fieldset form-field-full" @disabled($limitReached)>

                        {{-- Honeypot for bots; hidden from people and screen readers. --}}
                        <div class="contact-hp" aria-hidden="true">
                            <label for="contactWebsite">Website</label>
                            <input id="contactWebsite" name="website" type="text" tabindex="-1" autocomplete="off">
                        </div>

                        <label class="form-field" for="contactPhone">
                            <span>Phone <small>(optional)</small></span>
                            <input id="contactPhone" name="phone" type="tel" maxlength="40" autocomplete="tel"
                                   value="{{ old('phone') }}">
                            @error('phone')<small class="field-note">{{ $message }}</small>@enderror
                        </label>

                        <label class="form-field" for="contactTopic">
                            <span>What's it about?</span>
                            <select id="contactTopic" name="topic" required>
                                @foreach ($topics as $value => $label)
                                    <option value="{{ $value }}" @selected(old('topic', request('topic', 'order')) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('topic')<small class="field-note">{{ $message }}</small>@enderror
                        </label>

                        <label class="form-field form-field-full" for="contactOrder">
                            <span>Order number <small>(optional)</small></span>
                            <input id="contactOrder" name="order_number" type="text" maxlength="60"
                                   placeholder="e.g. {{ config('store.order_prefix') }}-20261209-AB12CD34"
                                   value="{{ old('order_number', request('order')) }}">
                            @error('order_number')<small class="field-note">{{ $message }}</small>@enderror
                        </label>

                        <label class="form-field form-field-full" for="contactMessage">
                            <span>Message</span>
                            <textarea id="contactMessage" name="message" rows="6" maxlength="5000" required>{{ old('message') }}</textarea>
                            @error('message')<small class="field-note">{{ $message }}</small>@enderror
                        </label>

                        <div class="form-field-full">
                            <button type="submit" class="btn btn-primary btn-block">Send message</button>
                        </div>
                        </fieldset>
                    </form>
                </article>

                <aside class="card contact-aside" aria-label="Other ways to reach us">
                    <h2 class="card-title">Other ways to reach us</h2>
                    @if ($store['contact'] !== '')
                        <p>{{ $store['contact'] }}</p>
                    @endif
                    <p class="muted">Free delivery for neighbors in {{ $store['freeDeliveryAreas'] }}.</p>
                    <p class="muted">Checking on an order? <a href="{{ route('storefront.track') }}">Track it here</a> with your order number and email.</p>
                </aside>
            </div>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
