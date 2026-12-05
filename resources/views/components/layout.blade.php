{{--
    Simple public page. Pages made for a company's own customers (e.g. a quote) pass the company's brand:
    `brand` (name), `logo` (data URL) and `color`; without them, the Kiban logo and blue.
--}}
@props(['title' => null, 'brand' => null, 'logo' => null, 'color' => null, 'details' => []])
@php($color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $color) ? $color : '#044299')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ? $title.' · ' : '' }}{{ $brand ?? config('app.name') }}</title>
    {{-- A company page (brand given) never shows the Kiban icon: its logo, or a dot in its color (05/12/2026). --}}
    <link rel="icon" href="{{ $logo ?: ($brand ? 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><circle cx="16" cy="16" r="15" fill="'.$color.'"/></svg>') : asset('images/brand/favicon.png')) }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; font-family: Arial, Helvetica, sans-serif; background: #f4f5f7; color: #39383A; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .card { width: calc(100% - 32px); max-width: 460px; margin: 32px 16px; background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,.08); padding: 32px; }
        .logo { display: block; margin: 0 auto 20px; max-height: 52px; max-width: 220px; }
        .brand { text-align: center; font-size: 19px; font-weight: bold; color: {{ $color }}; margin: 0 0 18px; }
        h1 { font-size: 21px; margin: 0 0 8px; text-align: center; }
        p { text-align: center; color: #6b7280; font-size: 14px; line-height: 1.55; margin: 0 0 12px; }
        label { display: block; font-size: 14px; font-weight: bold; margin: 16px 0 6px; }
        .address { display: flex; align-items: center; border: 1px solid #d1d5db; border-radius: 8px; overflow: hidden; }
        .address input { flex: 1; min-width: 0; border: 0; padding: 11px 12px; font-size: 15px; }
        .address input:focus { outline: none; }
        .address:focus-within { outline: 2px solid {{ $color }}; border-color: {{ $color }}; }
        .address span { padding: 0 12px; color: #6b7280; font-size: 14px; background: #f9fafb; align-self: stretch; display: flex; align-items: center; }
        .button, button { display: block; width: 100%; margin-top: 20px; padding: 12px; background: {{ $color }}; color: #fff; border: 0; border-radius: 8px; font-size: 15px; font-weight: bold; cursor: pointer; text-align: center; text-decoration: none; }
        .button.secondary { background: #fff; color: {{ $color }}; border: 1px solid {{ $color }}; margin-top: 10px; }
        .muted { font-size: 13px; }
        .languages { position: absolute; top: 16px; right: 24px; display: flex; gap: 12px; font-size: 13px; }
        .languages a { color: #6b7280; text-decoration: none; } .languages a.active { color: {{ $color }}; font-weight: bold; }
    </style>
</head>
<body>
    <nav class="languages">
        @foreach (config('kiban.locales') as $code => $name)
            <a href="{{ route('locale.switch', $code) }}" @class(['active' => app()->getLocale() === $code])>{{ $name }}</a>
        @endforeach
    </nav>
    <main class="card">
        @if ($logo && $details)
            {{-- Logo at the top left, the company data under it in small print, running across the width (owner, 05/12/2026). --}}
            <div style="margin:0 0 18px;padding-bottom:12px;border-bottom:1px solid #eee;text-align:left">
                <img src="{{ $logo }}" alt="{{ $brand }}" style="display:block;max-height:48px;max-width:60%">
                <div style="margin-top:8px;font-size:11.5px;line-height:1.5;color:#6b7280;overflow-wrap:anywhere">
                    <strong style="color:#39383A">{{ $brand }}</strong>@foreach ($details as $line) · {{ $line }}@endforeach
                </div>
            </div>
        @elseif ($logo)
            <img class="logo" src="{{ $logo }}" alt="{{ $brand }}">
        @elseif ($brand)
            <div class="brand">{{ $brand }}</div>
            @foreach ($details as $line)<p class="muted" style="margin:-12px 0 14px">{{ $line }}</p>@endforeach
        @else
            <img class="logo" src="{{ asset('images/brand/logo.png') }}" alt="{{ config('app.name') }}">
        @endif
        {{ $slot }}
    </main>
</body>
</html>
