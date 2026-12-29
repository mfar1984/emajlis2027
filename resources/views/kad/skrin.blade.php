@inject('catalog', 'App\Support\CardCatalog')
{{-- Skrin dewan: projektor atau TV. Warna dan huruf nama mengikut kad majlis. --}}
<!DOCTYPE html>
<html lang="{{ config('site.locales.'.app()->getLocale().'.html') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $event->name }}, {{ __('menu.wall') }}</title>
    <meta name="robots" content="noindex">
    <link rel="icon" href="{{ site_image('icon') }}">
    @if ($design)<style>{!! $catalog->css([$design]) !!}</style>@endif
    @vite(['resources/css/app.css', 'resources/css/skrin.css', 'resources/js/skrin.js', ...(app()->getLocale() === 'zh' ? ['resources/css/zh.css'] : [])])
</head>
<body class="sk" @if ($design) data-design="{{ $design['slug'] }}" @endif @if ($over) data-over @else data-empty @endif>
    <main class="sk-stage" id="gambar" aria-label="{{ __('urus.tab.urus.album') }}"></main>
    {{-- Kad penuh bersama nama, dengan lukisan asal kerana gambar kecil kabur pada TV. --}}
    @if ($design)<div @class(['sk-card', 'sk-long' => mb_strlen($event->name) > 20]) aria-hidden="true"><x-marketing.kad-cover :samples="collect([$content])" :card="[...$design, 'thumb' => $design['art'] ?? null]" /></div>@endif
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
        <button type="button" class="sk-full" id="penuh" hidden aria-keyshortcuts="F"><svg width="22" height="22" viewBox="0 0 22 22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H3v5M14 3h5v5M8 19H3v-5M14 19h5v-5"/></svg>{{ __('skrin.full') }}<kbd aria-hidden="true">F</kbd></button>
        <script type="application/json" id="tetapan">@json($setup, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
    @endunless
</body>
</html>
