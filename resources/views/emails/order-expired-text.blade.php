{{ $storeName }}

Your order {{ $order->order_number }} was closed

We didn't receive your GCash payment of {{ $total }} before the payment window ended, so the order was closed and the items went back on sale. You haven't been charged.

@foreach ($items as $item)
- {{ $item }}
@endforeach

Already paid? Contact us with your GCash reference number and we'll sort it out: {{ $contactUrl }}

Shop again: {{ $shopUrl }}
My orders: {{ $ordersUrl }}
