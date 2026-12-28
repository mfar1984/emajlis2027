<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1c1c1f">
    <link rel="icon" href="/{{ config('site.images.icon') ?: 'favicon.svg' }}">
    @viteReactRefresh
    @vite(['resources/css/admin.css', 'resources/js/admin/app.tsx'])
    <x-inertia::head>
        <title>{{ __('admin.common.panel') }} {{ config('site.name') }}</title>
    </x-inertia::head>
</head>
<body>
    <x-inertia::app />
</body>
</html>
