@inject('catalog', 'App\Support\CardCatalog')
@php
    $locale = config('site.locales')[app()->getLocale()];
    $line = implode(', ', array_filter([$content['date'], $event->venue]));
    $over = $event->isOver();
    $parts = array_filter([
        'date' => 'M3 5h14v12H3zM3 9h14M7 3v4M13 3v4',
        'map' => $event->venue || $event->address ? 'M10 18s6-5.2 6-10A6 6 0 0 0 4 8c0 4.8 6 10 6 10zM10 10.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z' : null,
        'rsvp' => $event->rsvp_on ? 'M3 5h14v10H3zM3 5l7 6 7-6' : null,
        'wishes' => $event->wishes_on ? 'M3 4h14v10H9l-4 3.5V14H3zM7 8h6M7 11h3' : null,
        'gift' => $event->gift_on ? 'M3 8h14v9H3zM2 5h16v3H2zM10 5v12M10 5C8 1 4 3 6 5M10 5c2-4 6-2 4 0' : null,
    ]);
    // Selepas menjawab atau membetulkan borang, kad terus terbuka di bahagian RSVP. Pratonton juga tidak perlu dibuka semula.
    $straight = $preview || $answered || $problems->isNotEmpty();
    $samples = collect([$content]);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale['html'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $event->name }}, {{ $content['kind'] }}</title>
    <meta name="description" content="{{ $line }}">
    <meta name="robots" content="noindex">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $content['kind'] }}: {{ $event->name }}">
    <meta property="og:description" content="{{ $line }}">
    <meta property="og:image" content="{{ route('kad.kongsi', $event->slug) }}?v={{ $design['slug'] }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="{{ $design['colours']['door'] }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>{!! $catalog->css([$design]) !!}</style>
    <script>document.documentElement.classList.add('js')</script>
    <noscript><style>.kad-door, .kad-seal { display: none !important; } .gerak-lapisan img, .kad-words *, .kad-cover * { opacity: 1 !important; transform: none !important; mask: none !important; }</style></noscript>
    @vite(['resources/css/app.css', 'resources/js/app.js', ...(app()->getLocale() === 'zh' ? ['resources/css/zh.css'] : [])])
</head>
<body class="jemput-laman font-sans antialiased" data-design="{{ $design['slug'] }}">
<div class="kad-motif" aria-hidden="true"></div>
<main class="jemput" x-data="jemputan(@js($content), @js($straight))" data-bukaan="{{ $design['opening'] }}" @if ($design['art']) data-lukisan @endif>
    <div class="kad-screen" data-open="{{ $straight ? 'true' : 'false' }}" x-bind:data-open="open ? 'true' : 'false'">
        <div class="kad-paper" x-ref="paper" tabindex="-1" x-bind:inert="! open">
            <x-marketing.kad-cover :samples="$samples" :card="$design" live moving />
            <section>
                @if ($rsvp)<p class="kad-untuk">{{ __('jemput.for') }}<b>{{ $rsvp->name }}</b></p>@endif
                <p>{{ $content['host'] }}</p>
                @if ($content['by'])<b class="kad-name">{{ $content['by'] }}</b>@endif
                <p>{{ $content['invite'] }}</p>
                <b class="kad-name kad-big">{{ $event->name }}</b>
            </section>
            @if ($event->cameraOpen() || $event->guestsMayView())
                <section class="kad-kamera">
                    <h2>{{ __($event->cameraOpen() ? 'jemput.camera' : 'jemput.album') }}</h2>
                    @if ($event->cameraOpen())<p>{{ __('jemput.camera.about', ['n' => $event->shots]) }}</p><a class="kad-choice kad-button kad-lebar" href="{{ $event->cameraUrl($rsvp?->seat_table) }}@if ($rsvp)#{{ http_build_query(['nama' => $rsvp->name]) }}@endif">{{ __('kamera.open') }}</a>@endif
                    @if ($event->guestsMayView())<a class="kad-choice kad-lebar" href="{{ route('kad.album', $event->slug) }}">{{ __('kamera.album') }}</a>@endif
                </section>
            @endif
            <section data-part="date">
                <h2>{{ __('jemput.when') }}</h2>
                <b>{{ $content['day'] }}</b>
                @if ($content['time'])<p>{{ $content['time'] }}</p>@endif
                @if ($event->count_on && $content['at'] && ! $over)
                    <div class="kad-count mt-4" x-show="! begun" role="timer" aria-label="{{ __('kad.count') }}">
                        @foreach (['days', 'hours', 'minutes', 'seconds'] as $unit)<span><b x-text="left.{{ $unit }}">0</b>{{ __("kad.$unit") }}</span>@endforeach
                    </div>
                @endif
            </section>
            @if (isset($parts['map']))
                <section data-part="map">
                    <h2>{{ __('kad.map') }}</h2>
                    @if ($event->venue)<b>{{ $event->venue }}</b>@endif
                    @if ($event->address)<p class="whitespace-pre-line">{{ $event->address }}</p>@endif
                    @if ($maps)<div class="kad-row">@foreach ($maps as $name => $url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="kad-choice">{{ $name }}</a>@endforeach</div>@endif
                </section>
            @endif
            @if ($content['programme'])
                <section>
                    <h2>{{ __('kad.programme') }}</h2>
                    <ol class="kad-list kad-atur">@foreach ($content['programme'] as $row)<li><b>{{ $row['time'] }}</b><span>{{ $row['what'] }}</span></li>@endforeach</ol>
                </section>
            @endif
            @if ($event->rsvp_on)<x-kad.rsvp :$event :$rsvp :$problems :$input :$answered :$preview :$table :$over />@endif
            @if ($event->wishes_on)
                <section data-part="wishes">
                    <h2>{{ __('kad.wishes') }}</h2>
                    @if ($wishes->isEmpty())<p>{{ __('jemput.wishes.none') }}</p>@else
                        <ul class="kad-wishes">@foreach ($wishes as $wish)<li><b>{{ $wish->name }}</b><span>{{ $wish->wish }}</span></li>@endforeach</ul>
                    @endif
                    @if ($event->rsvp_on && ! $over)<button type="button" class="kad-choice kad-lebar" x-on:click="jump('rsvp')">{{ __('kad.write') }}</button>@endif
                </section>
            @endif
            @if ($event->gift_on && ($qr || $event->gift_account))
                <section data-part="gift">
                    <h2>{{ __('kad.gift') }}</h2>
                    @if ($qr)<img class="kad-duit" src="{{ $qr }}" alt="{{ __('jemput.qr') }}" loading="lazy">@endif
                    @if ($event->gift_bank)<p>{{ $event->gift_bank }}</p>@endif
                    @if ($event->gift_name)<b>{{ $event->gift_name }}</b>@endif
                    @if ($event->gift_account)
                        <div x-data="copy(@js(preg_replace('/\s+/', '', $event->gift_account)))">
                            <p class="font-mono">{{ $event->gift_account }}</p>
                            <button type="button" class="kad-choice kad-lebar" x-on:click="run" x-text="done ? @js(__('jemput.copied')) : @js(__('jemput.copy'))" aria-live="polite">{{ __('jemput.copy') }}</button>
                        </div>
                    @endif
                </section>
            @endif
            <p class="kad-kaki"><a href="{{ lroute('home') }}" @if ($preview) target="_top" @endif>{{ __('jemput.made', ['site' => config('site.name')]) }}</a></p>
        </div>
        <nav class="kad-dock" style="--bilangan:{{ count($parts) }}" aria-label="{{ __('kad.sections') }}" x-bind:inert="! open">
            @foreach ($parts as $part => $path)<button type="button" x-on:click="jump('{{ $part }}')"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ __("jemput.dock.$part") }}</button>@endforeach
        </nav>
        <div class="kad-door" aria-hidden="true"><i></i></div>
        <div class="kad-door kad-door-right" aria-hidden="true"><i></i></div>
        <button type="button" class="kad-seal" x-on:click="unseal" x-bind:tabindex="open ? -1 : 0"><b aria-hidden="true">{{ $content['initials'] }}</b><span>{{ __('kad.open') }}</span></button>
        @if ($event->song && ! $preview)
            <audio x-ref="song" src="{{ route('kad.lagu', $event->slug) }}?v={{ $event->song_id }}" loop preload="none"></audio>
            <button type="button" class="kad-lagu" x-show="open" x-cloak x-on:click="toggle" x-bind:aria-pressed="playing ? 'true' : 'false'" aria-label="{{ __('jemput.song') }}">
                <svg width="22" height="22" viewBox="0 0 22 22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8.5v5h3l4.5 4v-13l-4.5 4z"/><path x-show="playing" d="M14.5 8a4 4 0 0 1 0 6M17 5.5a7.5 7.5 0 0 1 0 11"/><path x-show="! playing" d="M15 8.5l5 5M20 8.5l-5 5"/></svg>
            </button>
        @endif
    </div>
</main>
</body>
</html>
