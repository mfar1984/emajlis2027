@props(['title', 'event' => null, 'at' => null, 'head' => null, 'seating' => false])
{{-- Rangka dashboard pelanggan. Halaman susun meja memuatkan pelan React, jadi ia tidak memakai app.css. --}}
@php
    $tabs = $event ? ['urus' => 'home', 'urus.kad' => 'card', 'urus.tetamu' => 'users', 'urus.album' => 'cam', 'urus.lagi' => 'more'] : [];
    $me = auth('customer')->user();
@endphp
<!DOCTYPE html>
<html lang="{{ config('site.locales.'.app()->getLocale().'.html') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title }} | {{ config('site.name') }}</title>
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    {{ $head }}
    <script>document.documentElement.classList.add('js')</script>
    @if ($seating)
        @viteReactRefresh
        @vite(['resources/css/seating.css', 'resources/js/customer/app.tsx'])
    @else
        @vite(['resources/css/app.css', 'resources/css/dash.css', 'resources/js/app.js'])
    @endif
</head>
<body class="dash">
    <header class="d-top">
        <div>
            <a class="d-logo" href="{{ lroute('majlis') }}" aria-label="{{ config('site.name') }}, {{ __('majlis.title') }}"><svg width="24" height="24" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M3 9V6a3 3 0 0 1 3-3h3M19 3h3a3 3 0 0 1 3 3v3M25 19v3a3 3 0 0 1-3 3h-3M9 25H6a3 3 0 0 1-3-3v-3"/><circle cx="14" cy="14" r="4.6" fill="var(--d-acc)" stroke="none"/></svg>{{ config('site.name') }}</a>
            <nav class="d-nav" aria-label="{{ __('nav.menu') }}">@foreach ($tabs as $tab => $icon)<a href="{{ lroute($tab, ['event' => $event]) }}" @if ($tab === $at) aria-current="page" @endif>{{ __("urus.tab.$tab") }}</a>@endforeach</nav>
            <a class="d-av" href="{{ lroute('akaun') }}" aria-label="{{ __('urus.account') }}, {{ $me->name }}">{{ Str::upper(Str::substr($me->name, 0, 1)) }}</a>
        </div>
    </header>
    <main class="d-main" id="kandungan">{{ $slot }}</main>
    @if ($tabs)<nav class="d-btm" aria-label="{{ __('nav.menu') }}">@foreach ($tabs as $tab => $icon)<a href="{{ lroute($tab, ['event' => $event]) }}" @if ($tab === $at) aria-current="page" @endif><x-customer.icon :name="$icon" />{{ __("urus.tab.$tab") }}</a>@endforeach</nav>@endif
    @if (session('done'))<p class="d-toast" role="status" x-data="{ on: true }" x-init="setTimeout(() => { on = false }, 3000)" x-show="on" x-transition.opacity>{{ session('done') }}</p>@endif
</body>
</html>
