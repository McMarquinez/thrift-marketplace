{{-- Store name as a logo. When it ends in "dibs" (Findibs), that part gets the accent colour so the single "d" reads clearly: Fin·dibs. --}}
@php
    $name = (string) ($store['name'] ?? config('store.name'));
    $split = preg_match('/^(.+?)(dibs)$/i', $name, $m) ? [$m[1], $m[2]] : null;
@endphp
@if ($split)<span {{ $attributes->merge(['class' => 'wordmark']) }}>{{ $split[0] }}<span class="wordmark-accent">{{ $split[1] }}</span></span>@else<span {{ $attributes->merge(['class' => 'wordmark']) }}>{{ $name }}</span>@endif
