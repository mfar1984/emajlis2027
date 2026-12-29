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
<body class="sk" data-style="{{ $event->screen_style }}" @if ($design) data-design="{{ $design['slug'] }}" @endif @if ($over) data-over @else data-empty @endif>
    <div class="sk-latar" id="latar" hidden></div>
    <main class="sk-pentas" id="pentas" aria-label="{{ __('urus.tab.urus.album') }}"></main>
    {{-- Kad penuh bersama nama, dengan lukisan asal kerana gambar kecil kabur pada TV. --}}
    @if ($design)<div @class(['sk-card', 'sk-long' => mb_strlen($event->name) > 20]) aria-hidden="true"><x-marketing.kad-cover :samples="collect([$content])" :card="[...$design, 'thumb' => $design['art'] ?? null]" /></div>@endif
    <aside class="sk-side">
        <header>
            <p data-t="kind">{{ $content['kind'] }}</p>
            <h1 data-huruf="{{ $design['font'] ?? 'klasik' }}" @class(['sk-long' => mb_strlen($event->name) > 20]) style="--huruf: {{ max(array_map('mb_strlen', explode(' ', $event->name))) }}">{{ $event->name }}</h1>
        </header>
        @if ($over)
            <p class="sk-end">{{ __('skrin.over') }}</p>
        @else
            {{-- Sebelum gambar pertama, logo berbaris di sini supaya kod QR tidak tertutup. --}}
            <div class="sk-penaja" data-logo hidden></div>
            <figure class="sk-wish" id="ucapan" hidden><blockquote></blockquote><figcaption></figcaption></figure>
            <div class="sk-qr">
                <svg viewBox="-2 -2 {{ $qr['size'] + 4 }} {{ $qr['size'] + 4 }}" role="img" aria-label="{{ __('skrin.scan') }}"><path fill="#fff" d="M-2-2h{{ $qr['size'] + 4 }}v{{ $qr['size'] + 4 }}H-2z"/><path fill="#1c1917" d="{{ $qr['path'] }}"/></svg>
                <p><b data-t="scan">{{ __('skrin.scan') }}</b><span data-t="scan.about">{{ __('skrin.scan.about') }}</span></p>
            </div>
        @endif
    </aside>
    @unless ($over)
        {{-- Semasa gambar berputar: nama di satu sudut dan kod QR yang boleh diseret. --}}
        <header class="sk-nama" id="nama"><p data-t="kind">{{ $content['kind'] }}</p><h2 @class(['sk-panjang' => mb_strlen($event->name) > 20]) style="--huruf: {{ max(array_map('mb_strlen', explode(' ', $event->name))) }}">{{ $event->name }}</h2><p id="kira"></p><img id="logo" alt="" hidden></header>
        <aside class="sk-kod" id="kod"><b></b></aside>
        <div class="sk-logo" data-logo aria-hidden="true" hidden></div>
        @if ($setup['until'])<div class="sk-detik" id="detik" role="timer" hidden><span data-t="count">{{ __('skrin.count') }}</span><b></b></div>@endif
        <section class="sk-cabut" id="cabut" aria-live="polite" hidden></section>
        <p class="sk-contoh" id="contoh" hidden></p>
        <div class="sk-bar" id="bar" role="toolbar" hidden></div>
        <section class="sk-set" id="set" role="dialog" hidden></section>
        @foreach (App\Support\HallScreen::STYLES as $style)<template id="mini-{{ $style }}"><x-skrin.gaya :name="$style" /></template>@endforeach
        <script type="application/json" id="tetapan">@json($setup, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
    @endunless
</body>
</html>
