@props(['event', 'title'])
{{-- Rangka halaman kamera dan album tetamu. --}}
<!DOCTYPE html>
<html lang="{{ config('site.locales.'.app()->getLocale().'.html') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title }}, {{ $event->name }}</title>
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#1d1310">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/css/kamera.css', 'resources/js/app.js', ...(app()->getLocale() === 'zh' ? ['resources/css/zh.css'] : [])])
</head>
<body class="km font-sans antialiased">{{ $slot }}</body>
</html>
