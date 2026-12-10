{{ $storeName }}: new drop is live

Fresh steals just landed. Most are one of one.
@if (trim($intro) !== '')

{{ $intro }}
@endif

@foreach ($products as $product)
- {{ $product['name'] }}: {{ $product['price'] }}@if ($product['retail']) (retail {{ $product['retail'] }})@endif

  {{ $product['url'] }}
@endforeach

Shop the drop: {{ $shopUrl }}
First to check out gets it. We don't restock.

You're getting this because you asked {{ $storeName }} to tell you about new drops.
Unsubscribe: {{ $unsubscribeUrl }}
