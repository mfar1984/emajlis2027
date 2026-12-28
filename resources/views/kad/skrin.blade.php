@inject('catalog', 'App\Support\CardCatalog')
{{-- Skrin dewan: projektor atau TV. Warna dan huruf nama mengikut kad majlis. --}}
<!DOCTYPE html>
<html lang="{{ config('site.locales.'.app()->getLocale().'.html') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $event->name }}, {{ __('menu.wall') }}</title>
    <meta name="robots" content="noindex">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @if ($design)<style>{!! $catalog->css([$design]) !!}</style>@endif
    @vite(['resources/css/app.css', 'resources/css/skrin.css', 'resources/js/skrin.js', ...(app()->getLocale() === 'zh' ? ['resources/css/zh.css'] : [])])
</head>
<body class="sk" @if ($design) data-design="{{ $design['slug'] }}" @endif @if ($over) data-over @else data-empty @endif>
    <main class="sk-stage" id="gambar" aria-label="{{ __('urus.tab.urus.album') }}"></main>
    @if ($design['art'] ?? null)<img class="sk-card" src="{{ $design['art'] }}" alt="">@endif
    <aside class="sk-side">
        <header>
            <p>{{ $content['kind'] }}</p>
            <h1 data-huruf="{{ $design['font'] ?? 'klasik' }}" @class(['sk-long' => mb_strlen($event->name) > 20])>{{ $event->name }}</h1>
        </header>
        @if ($over)
            <p class="sk-end">{{ __('skrin.over') }}</p>
        @else
            <figure class="sk-wish" id="ucapan" hidden><blockquote></blockquote><figcaption></figcaption></figure>
            <div class="sk-qr">
                <svg viewBox="-2 -2 {{ $qr['size'] + 4 }} {{ $qr['size'] + 4 }}" role="img" aria-label="{{ __('skrin.scan') }}"><path fill="#fff" d="M-2-2h{{ $qr['size'] + 4 }}v{{ $qr['size'] + 4 }}H-2z"/><path fill="#1c1917" d="{{ $qr['path'] }}"/></svg>
                <p><b>{{ __('skrin.scan') }}</b><span>{{ __('skrin.scan.about') }}</span></p>
            </div>
        @endif
    </aside>
    @unless ($over)
        <button type="button" class="sk-full" id="penuh" hidden>{{ __('skrin.full') }}</button>
        <script type="application/json" id="tetapan">@json($setup, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
    @endunless
</body>
</html>
