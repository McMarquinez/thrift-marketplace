@php
    use App\Services\OrderWorkflow;

    $next = OrderWorkflow::nextStep($entry);
    $confirm = $entry->status === \App\Models\Order::STATUS_PENDING_PAYMENT
        ? 'Confirm you received the GCash payment for '.$entry->order_number.'? This finalizes stock.'
        : (OrderWorkflow::cashDue($entry) && ($next['status'] ?? null) === \App\Models\Order::STATUS_COMPLETED
            ? 'Confirm you collected '.\App\Support\Store::money((float) $entry->total).' in cash for '.$entry->order_number.'?'
            : null);
@endphp

@if ($next)
    <form method="POST" action="{{ route('admin.order.advance', ['id' => $entry->id]) }}" class="d-inline-block"
          @if ($confirm) onsubmit="return confirm(@js($confirm));" @endif>
        @csrf
        <input type="hidden" name="from" value="{{ $entry->status }}">
        <button type="submit" class="btn btn-sm btn-success order-next-btn" title="Move to the next step">
            <i class="la {{ $next['icon'] }}"></i> {{ $next['label'] }}
        </button>
    </form>
@endif

@if (OrderWorkflow::canCancel($entry))
    <form method="POST" action="{{ route('admin.order.cancel', ['id' => $entry->id]) }}" class="d-inline-block"
          onsubmit="return confirm(@js('Cancel '.$entry->order_number.'? Items go back in stock and any points are returned.'));">
        @csrf
        <button type="submit" class="btn btn-sm btn-link text-danger" title="Cancel this order">
            <i class="la la-times"></i> Cancel
        </button>
    </form>
@endif
