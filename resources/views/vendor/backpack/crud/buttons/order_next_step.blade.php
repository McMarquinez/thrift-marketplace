@php
    use App\Models\Order;
    use App\Services\OrderWorkflow;
    use App\Support\Store;

    $next = OrderWorkflow::nextStep($entry);
    $confirm = match (true) {
        $entry->status === Order::STATUS_PENDING_PAYMENT => [
            'title' => 'Mark '.$entry->order_number.' as paid?',
            'message' => 'Only continue if you received '.Store::money((float) $entry->total).' in GCash. This finalizes stock.',
            'ok' => 'Yes, mark paid',
        ],
        OrderWorkflow::cashDue($entry) && ($next['status'] ?? null) === Order::STATUS_COMPLETED => [
            'title' => 'Cash received?',
            'message' => 'Confirm you collected '.Store::money((float) $entry->total).' in cash for '.$entry->order_number.'.',
            'ok' => 'Yes, cash received',
        ],
        default => null,
    };
@endphp

@if ($next)
    <form method="POST" action="{{ route('admin.order.advance', ['id' => $entry->id]) }}" class="d-inline-block"
          @if ($confirm) data-confirm-title="{{ $confirm['title'] }}" data-confirm="{{ $confirm['message'] }}" data-confirm-ok="{{ $confirm['ok'] }}" @endif>
        @csrf
        <input type="hidden" name="from" value="{{ $entry->status }}">
        <button type="submit" class="btn btn-sm btn-success order-next-btn" title="Move to the next step">
            <i class="la {{ $next['icon'] }}"></i> {{ $next['label'] }}
        </button>
    </form>
@endif

@if (OrderWorkflow::canCancel($entry))
    <form method="POST" action="{{ route('admin.order.cancel', ['id' => $entry->id]) }}" class="d-inline-block"
          data-confirm-title="Cancel {{ $entry->order_number }}?"
          data-confirm="Items go back in stock and any points are returned. This can't be undone."
          data-confirm-ok="Cancel order"
          data-confirm-tone="danger">
        @csrf
        <button type="submit" class="btn btn-sm btn-link text-danger" title="Cancel this order">
            <i class="la la-times"></i> Cancel
        </button>
    </form>
@endif
