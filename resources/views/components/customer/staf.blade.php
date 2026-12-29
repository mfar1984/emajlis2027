@props(['title', 'event', 'at' => null, 'head' => null, 'back' => null])
{{-- Rangka Studio kad dan penyunting skrin dewan apabila staf membukanya dari panel admin. --}}
<!DOCTYPE html>
<html lang="{{ config('site.locales.'.app()->getLocale().'.html') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $event->name }} | {{ $title }}</title>
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="{{ site_image('icon') }}">
    {{ $head }}
    <script>document.documentElement.classList.add('js')</script>
    @vite(['resources/css/app.css', 'resources/css/kamera.css', 'resources/css/dash.css', 'resources/js/app.js'])
</head>
<body class="dash" @if (config('admin.security.idle_minutes')) x-data="staf" @endif>
    <div class="d-shell d-staf">
        <header class="d-top">
            <div>
                <a class="d-btn" href="{{ $back ?? route('admin.events.show', [$event, 'tab' => 'card'], false) }}"><x-customer.icon name="back" />{{ __('admin.common.back') }}</a>
                <p class="d-path"><b>{{ $event->name }}</b> <span>{{ $event->customer->name }}</span></p>
            </div>
        </header>
        <main class="d-main" id="content">{{ $slot }}</main>
    </div>
</body>
</html>
