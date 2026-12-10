{{-- Who we are and how to reach us. Used by the Privacy Policy and Terms. --}}
@php
    $legalName = $store['businessName'] !== '' ? $store['businessName'] : $store['name'];
@endphp
<ul class="legal-contact">
    <li><strong>Business:</strong> {{ $legalName }}@if ($store['businessName'] !== '' && $store['businessName'] !== $store['name']) (operating as {{ $store['name'] }})@endif</li>
    @if ($store['businessAddress'] !== '')
        <li><strong>Address:</strong> {{ $store['businessAddress'] }}</li>
    @endif
    @if ($store['email'] !== '')
        <li><strong>Email:</strong> <a href="mailto:{{ $store['email'] }}">{{ $store['email'] }}</a></li>
    @endif
    @if ($store['contact'] !== '')
        <li><strong>Phone / chat:</strong> {{ $store['contact'] }}</li>
    @endif
    <li><strong>Online:</strong> the <a href="{{ route('storefront.contact') }}">Contact Us</a> page (after logging in)</li>
</ul>
