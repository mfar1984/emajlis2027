<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ config('site.name') }}</title>
    <style>body{margin:0;min-height:100vh;display:grid;place-content:center;padding:24px;background:#FAF8F5;color:#1C1917;font:18px/1.6 system-ui,sans-serif}h1{font:400 40px/1.1 Georgia,serif;margin:0 0 16px}p{margin:0 0 10px;max-width:34em}</style>
</head>
<body>
    <h1>{{ config('site.name') }}</h1>
    {{-- Bahasa pelawat tidak diketahui di sini, jadi ketiga-tiganya dipaparkan. --}}
    @foreach (array_keys(config('site.locales')) as $locale)
        <p lang="{{ config("site.locales.$locale.html") }}">{{ __('error.blocked', locale: $locale) }}</p>
    @endforeach
</body>
</html>
