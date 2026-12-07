{{-- Lets phones install the app (icon on the home screen). A white label company installs with its own name, logo and color. --}}
@php
    $brand = app(\App\Support\CompanyBrand::class);
    $ownBrand = $brand->whiteLabel();
    $company = app(\App\Tenancy\TenantContext::class)->current();
    $root = \App\Support\Vanity::appUrl();
@endphp
<link rel="manifest" href="{{ $root }}/manifest.webmanifest{{ $ownBrand ? '?empresa='.$company?->subdomain : '' }}">
<meta name="theme-color" content="{{ $ownBrand ? $brand->accent() : config('kiban.brand.blue') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ $brand->name() }}">
<link rel="apple-touch-icon" href="{{ $ownBrand ? ($brand->logo() !== null ? $root.'/manifest-icon.png?empresa='.$company?->subdomain : $brand->favicon()) : asset('images/brand/icon.png') }}">
{{-- Phone: tabs above a list wrap to a second line instead of being cut at the side ("Cance..."). --}}
<style>
    @media (max-width: 640px) {
        .fi-tabs:not(.fi-vertical) { flex-wrap: wrap; overflow-x: visible; row-gap: .25rem; }
    }
</style>
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
    }
</script>
