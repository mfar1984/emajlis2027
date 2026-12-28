<!DOCTYPE html>
<html lang="{{ config('site.locales.'.app()->getLocale().'.html') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('error.503') }}</title>
    <style>body{margin:0;min-height:100vh;display:grid;place-content:center;padding:24px;background:#FAF8F5;color:#1C1917;font:18px/1.6 system-ui,sans-serif}p{white-space:pre-line;max-width:34em}h1{font:400 48px/1.05 Georgia,serif;margin:0 0 16px;max-width:14em}</style>
</head>
<body>
    <h1>{{ __('error.503') }}</h1>
    <p>{{ config('site.notice') ?: __('error.503.body') }}</p>
</body>
</html>
