{{-- "Cancel order" button and the reason form it opens. Needs $order; $back = 'confirmation' to return there. --}}
@php
    $dialogId = 'cancelOrder-'.$order->id;
    $hasErrors = $errors->any() && old('cancel_order') === $order->order_number;
@endphp
<button type="button" class="btn btn-link-danger btn-sm" data-open-dialog="{{ $dialogId }}">Cancel order</button>

<dialog id="{{ $dialogId }}" class="cancel-dialog" aria-labelledby="{{ $dialogId }}-title" @if ($hasErrors) data-open-on-load @endif>
    <form method="POST" action="{{ route('storefront.orders.cancel', $order->order_number) }}" class="cancel-form">
        @csrf
        <input type="hidden" name="cancel_order" value="{{ $order->order_number }}">
        @isset($back)
            <input type="hidden" name="back" value="{{ $back }}">
        @endisset

        <h2 id="{{ $dialogId }}-title" class="cancel-title">Cancel order {{ $order->order_number }}?</h2>
        <p class="muted small">Your items go back on sale and any points you used are returned. This can't be undone.</p>

        @if ($hasErrors)
            <p class="form-status error" role="alert">{{ $errors->first() }}</p>
        @endif

        <fieldset class="cancel-reasons">
            <legend>Why are you cancelling?</legend>
            @foreach (\App\Models\Order::CUSTOMER_CANCEL_REASONS as $key => $label)
                <label class="cancel-reason">
                    <input type="radio" name="reason" value="{{ $key }}" required @checked($hasErrors && old('reason') === $key)>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </fieldset>

        <label class="form-field" for="{{ $dialogId }}-details">
            <span>Anything else? <small>(required for "Other reason")</small></span>
            <textarea id="{{ $dialogId }}-details" name="details" rows="2" maxlength="400">{{ $hasErrors ? old('details') : '' }}</textarea>
        </label>

        <div class="cancel-actions">
            <button type="button" class="btn btn-outline" data-close-dialog>Keep my order</button>
            <button type="submit" class="btn btn-danger">Cancel order</button>
        </div>
    </form>
</dialog>
