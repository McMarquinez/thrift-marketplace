    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
@php
    // Link-preview tags (Messenger, Facebook, Viber, X…). Pages can override any of these.
    $metaTitle = $metaTitle ?? ($store['name'].' — '.$store['tagline']);
    $metaDescription = $metaDescription ?? ($store['tagline'].' Steals way under the usual price, each with an honest condition note. Call dibs before someone else does. Free delivery nearby.');
    $metaUrl = $metaUrl ?? url()->current();
    $metaType = $metaType ?? 'website';
    $metaImage = $metaImage ?? url('brand/findibs-avatar.png');
    $metaImageSize = $metaImageSize ?? [1024, 1024];
    $metaImageAlt = $metaImageAlt ?? $store['name'];
@endphp
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="theme-color" content="#0f5c47">
    <link rel="canonical" href="{{ $metaUrl }}">
    <meta property="og:site_name" content="{{ $store['name'] }}">
    <meta property="og:type" content="{{ $metaType }}">
    <meta property="og:url" content="{{ $metaUrl }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:image" content="{{ $metaImage }}">
    <meta property="og:image:width" content="{{ $metaImageSize[0] }}">
    <meta property="og:image:height" content="{{ $metaImageSize[1] }}">
    <meta property="og:image:alt" content="{{ $metaImageAlt }}">
    <meta property="og:locale" content="en_PH">
    <meta name="twitter:card" content="{{ $metaImageSize[0] > $metaImageSize[1] ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $metaImage }}">
@isset($metaPrice)
    <meta property="product:price:amount" content="{{ number_format($metaPrice, 2, '.', '') }}">
    <meta property="product:price:currency" content="PHP">
    <meta property="product:availability" content="{{ $metaInStock ? 'in stock' : 'out of stock' }}">
@endisset
@isset($jsonLd)
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endisset
    <title>{{ isset($pageTitle) ? $pageTitle.' · '.$store['name'] : $store['name'].' — '.$store['tagline'] }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
