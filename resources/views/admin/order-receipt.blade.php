@php
    use App\Models\Order;
    use App\Services\OrderWorkflow;
    use App\Support\AdminDashboard;
    use App\Support\Store;

    // Receipt for an 80 mm thermal printer (about 72 mm printable). Black text only.
    // The customer's phone number is left off on purpose.
    $money = fn ($v) => '₱'.number_format((float) $v, 2);
    $storeName = Store::name();
    $businessName = (string) Store::setting('business_name', config('store.business_name'));
    $businessAddress = (string) Store::setting('business_address', config('store.business_address'));
    $contact = (string) Store::setting('store_contact', config('store.contact'));
    $pickup = $order->delivery_method === Store::DELIVERY_PICKUP;
    $paid = $order->payment_status === 'paid';
    $closed = in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED], true);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $order->order_number }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; color: #000; }
        body { font: 12px/1.35 "Consolas", "Courier New", ui-monospace, monospace; }
        .receipt { width: 72mm; margin: 0 auto; padding: 4mm 0 6mm; }
        .center { text-align: center; }
        .logo { display: block; width: 14mm; height: 14mm; margin: 0 auto 2mm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .store { font-size: 16px; font-weight: 700; letter-spacing: .02em; }
        .muted { font-size: 11px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .row > :last-child { text-align: right; white-space: nowrap; }
        .item { margin-bottom: 3px; }
        .item-name { word-break: break-word; }
        .total { font-size: 15px; font-weight: 700; }
        .stamp { font-weight: 700; font-size: 14px; border: 2px solid #000; padding: 2px 6px; display: inline-block; margin: 4px 0; }
        .label { font-weight: 700; }
        .wrap { white-space: pre-line; word-break: break-word; }

        .screen-bar { font-family: system-ui, sans-serif; text-align: center; padding: 12px; background: #f3f4f6; border-bottom: 1px solid #ddd; }
        .screen-bar button { font: inherit; padding: 6px 16px; margin: 0 4px; cursor: pointer; }
        @media screen { body { background: #e5e7eb; min-height: 100vh; } .receipt { background: #fff; padding: 4mm; width: 80mm; margin: 16px auto; box-shadow: 0 1px 4px rgba(0,0,0,.15); } }
        @media print { .screen-bar { display: none; } }
    </style>
</head>
<body>
    <div class="screen-bar">
        <button type="button" onclick="window.print()">Print receipt</button>
        <button type="button" onclick="window.close()">Close</button>
    </div>

    <main class="receipt">
        <div class="center">
            {{-- Store mark (public/brand/findora-mark.svg) in pure black and white: thermal printers can't print colour. --}}
            <svg class="logo" viewBox="0 0 48 48" role="img" aria-label="{{ $storeName }} logo">
                <rect width="48" height="48" rx="13" fill="#000"/>
                <circle cx="21" cy="21" r="10.25" fill="none" stroke="#fff" stroke-width="4.5"/>
                <path d="M28.6 28.6 36 36" fill="none" stroke="#fff" stroke-width="5.5" stroke-linecap="round"/>
                <path d="M21 15.6c.55 3.4 2 4.85 5.4 5.4-3.4.55-4.85 2-5.4 5.4-.55-3.4-2-4.85-5.4-5.4 3.4-.55 4.85-2 5.4-5.4Z" fill="#fff"/>
            </svg>
            <div class="store">{{ $storeName }}</div>
            @if ($businessName && $businessName !== $storeName)
                <div class="muted">{{ $businessName }}</div>
            @endif
            @if ($businessAddress)
                <div class="muted wrap">{{ $businessAddress }}</div>
            @endif
            @if ($contact)
                <div class="muted">{{ $contact }}</div>
            @endif
        </div>

        <hr>

        <div class="row"><span>Order</span><span class="label">{{ $order->order_number }}</span></div>
        <div class="row"><span>Date</span><span>{{ $order->created_at?->format('M j, Y g:i A') }}</span></div>
        <div class="row"><span>Status</span><span>{{ OrderWorkflow::stageLabel($order) }}</span></div>

        @if ($closed)
            <div class="center"><span class="stamp">{{ strtoupper($order->status) }}</span></div>
        @endif

        <hr>

        <div><span class="label">{{ $order->customer_name }}</span></div>
        <div>{{ AdminDashboard::deliveryLabel($order->delivery_method) }}</div>
        @if (! $pickup && $order->shipping_address)
            <div class="wrap">{{ $order->shipping_address }}</div>
        @endif
        @if ($order->shipment && ($order->shipment->courier || $order->shipment->tracking_number))
            <div>{{ $order->shipment->courier ?: 'Courier' }}@if ($order->shipment->tracking_number) · {{ $order->shipment->tracking_number }}@endif</div>
        @endif

        <hr>

        @foreach ($order->items as $item)
            <div class="item">
                <div class="item-name">{{ $item->product_name }}</div>
                <div class="row">
                    <span>{{ $item->quantity }} × {{ $money($item->unit_price) }}</span>
                    <span>{{ $money($item->subtotal) }}</span>
                </div>
            </div>
        @endforeach

        <hr>

        <div class="row"><span>Subtotal</span><span>{{ $money($order->subtotal) }}</span></div>
        @if ((float) $order->shipping_fee > 0)
            <div class="row"><span>Shipping</span><span>{{ $money($order->shipping_fee) }}</span></div>
        @endif
        @if ((float) $order->discount_amount > 0)
            <div class="row"><span>Promo{{ $order->promotion_code ? ' ('.$order->promotion_code.')' : '' }}</span><span>-{{ $money($order->discount_amount) }}</span></div>
        @endif
        @if ((float) $order->points_discount > 0)
            <div class="row"><span>Points ({{ Store::points($order->points_redeemed) }})</span><span>-{{ $money($order->points_discount) }}</span></div>
        @endif
        <div class="row total"><span>TOTAL</span><span>{{ $money($order->total) }}</span></div>

        <hr>

        <div class="row"><span>Payment</span><span>{{ Store::paymentLabel($order->payment_method, $order->delivery_method) }}</span></div>
        <div class="row">
            <span>Paid</span>
            <span class="label">
                @if ($paid)
                    YES{{ $order->paid_at ? ' · '.$order->paid_at->format('M j') : '' }}
                @elseif ($order->isCashOnDelivery() && ! $closed)
                    COLLECT {{ $money($order->total) }}
                @else
                    NO
                @endif
            </span>
        </div>
        @if ((float) $order->points_earned > 0 && ! $closed)
            <div class="row"><span>Points earned</span><span>{{ Store::points($order->points_earned) }}</span></div>
        @endif

        @if ($order->notes)
            <hr>
            <div class="label">Notes</div>
            <div class="wrap">{{ $order->notes }}</div>
        @endif

        <hr>

        <div class="center muted">
            <div>Thank you for shopping with {{ $storeName }}!</div>
            <div>Report wrong or damaged items within {{ Store::returnWindowDays() }} {{ str('day')->plural(Store::returnWindowDays()) }} of delivery.</div>
            <div>Printed {{ now()->format('M j, Y g:i A') }}</div>
        </div>
    </main>

    <script>
        // Open the print dialog as soon as the receipt is ready.
        window.addEventListener('load', () => setTimeout(() => window.print(), 150));
    </script>
</body>
</html>
