    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $store['name'] }} — {{ $store['tagline'] }} Free delivery for nearby neighbors.">
    <meta name="theme-color" content="#0f5c47">
    <meta property="og:title" content="{{ $store['name'] }}">
    <meta property="og:description" content="{{ $store['tagline'] }}">
    <meta property="og:type" content="website">
    <title>{{ isset($pageTitle) ? $pageTitle.' · '.$store['name'] : $store['name'].' — '.$store['tagline'] }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
