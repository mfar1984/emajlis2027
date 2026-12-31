@inject('catalog', 'App\Support\CardCatalog')
@php
    $locale = config('site.locales')[app()->getLocale()];
    $line = implode(', ', array_filter([$content['date'], $event->venue]));
    $over = $event->isOver();
    $parts = array_filter([
        'date' => 'M3 5h14v12H3zM3 9h14M7 3v4M13 3v4',
        'map' => $event->venue || $event->address || $maps ? 'M10 18s6-5.2 6-10A6 6 0 0 0 4 8c0 4.8 6 10 6 10zM10 10.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z' : null,
        'rsvp' => $event->rsvp_on ? 'M3 5h14v10H3zM3 5l7 6 7-6' : null,
        'wishes' => $event->wishes_on ? 'M3 4h14v10H9l-4 3.5V14H3zM7 8h6M7 11h3' : null,
        'gift' => $event->gift_on ? 'M3 8h14v9H3zM2 5h16v3H2zM10 5v12M10 5C8 1 4 3 6 5M10 5c2-4 6-2 4 0' : null,
    ]);
    // Selepas menjawab atau membetulkan borang, kad terus terbuka di bahagian RSVP. Pratonton juga tidak perlu dibuka semula.
    $straight = $preview && ! $closed || $answered || $problems->isNotEmpty();
    $samples = collect([$content]);
    $look = $drawn['look'];
    // Tanpa penutup, kad terbuka sendiri dan lagunya menunggu sentuhan pertama, kerana pelayar menghalang bunyi sebelum itu.
    $bare = $drawn['opening'] === 'terus';
    $scene = $drawn['scene'];
    $pair = fn (string $names) => preg_split('/\s+&\s+/', $names);
    $hijri = $look['hijri'] ? App\Support\CardLook::hijri($event->localStart(), $look['hijri_shift']) : null;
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
    <meta name="theme-color" content="{{ $drawn['colours']['door'] }}">
    <link rel="icon" href="{{ site_image('icon') }}">
    <style>{!! $catalog->css([$design]) !!}</style>
    <script>document.documentElement.classList.add('js')</script>
    <noscript><style>.kad-door, .kad-seal { display: none !important; } .gerak-lapisan img, .kad-words *, .kad-cover *, .kad-paper section { opacity: 1 !important; transform: none !important; mask: none !important; }</style></noscript>
    @vite(['resources/css/app.css', 'resources/js/app.js', ...($preview || $look['font'] || $look['text'] ? ['resources/css/huruf.css'] : []), ...(app()->getLocale() === 'zh' ? ['resources/css/zh.css'] : [])])
</head>
<body class="jemput-laman font-sans antialiased" data-design="{{ $design['slug'] }}" @if ($drawn['touched']) style="{{ $drawn['style'] }}" @endif>
@if ($preview)<script type="application/json" id="isi-kad">@json($content)</script>@endif
<div class="kad-motif" aria-hidden="true"></div>
<main class="jemput" x-data="jemputan(@js($content), @js($straight), @js($bare))" x-on:studio.window="studio($event.detail)" data-bukaan="{{ $drawn['opening'] }}" @if ($look['rule'] && ! $scene) data-pisah="{{ $look['rule'] }}" @endif @if ($scene && ! $look['fall']) data-tanpa-jatuh @endif @if ($drawn['back']) data-latar="{{ $drawn['back'] }}" @endif @if ($look['whole'] && ! $scene) data-semua @endif @if ($design['art']) data-lukisan @endif>
    <div class="kad-screen" data-open="{{ $straight ? 'true' : 'false' }}" x-bind:data-open="open ? 'true' : 'false'" @if ($scene) data-adegan="{{ $design['slug'] }}" @endif>
        @if ($scene)<x-kad.adegan :card="$design" data-p="adegan" />
        @elseif ($look['whole'])<div class="kad-semua" data-p="latar"><x-kad.latar :$design :$drawn /></div>@endif
        <div class="kad-paper" x-ref="paper" tabindex="-1" x-bind:inert="! open">
            <x-marketing.kad-cover :samples="$samples" :card="$design" :$drawn :$scene live moving data-p="muka" />
            <div data-p="isi">
            <section data-edit="invite" @class(['kad-undang' => $look['formal']])>
                @if ($scene && $design['greeting'])<p class="adegan-salam" lang="ar" dir="rtl">{{ $design['greeting'] }}</p>@endif
                @if ($rsvp)<p class="kad-untuk">{{ __('jemput.for') }}<b>{{ $rsvp->name }}</b></p>@endif
                @if ($look['formal'])
                    @if ($look['greeting'])<p>{{ $look['greeting'] }}</p>@endif
                    @foreach (array_filter([$look['hosts1'], $look['hosts2']]) as $hosts)
                        @unless ($loop->first)<p>{{ __('jemput.together') }}</p>@endunless
                        <b class="kad-name">@foreach ($pair($hosts) as $name)@unless ($loop->first)<br>&amp;<br>@endunless{{ $name }}@endforeach</b>
                    @endforeach
                    <p class="whitespace-pre-line">{{ $look['invite'] ?? $content['invite'] }}</p>
                    <b class="kad-name kad-big">@foreach (array_filter([$look['full1'], $look['full2']]) ?: $pair($event->name) as $name)@unless ($loop->first)<br>&amp;<br>@endunless{{ $name }}@endforeach</b>
                @else
                    <p>{{ $content['host'] }}</p>
                    @if ($content['by'])<b class="kad-name">{{ $content['by'] }}</b>@endif
                    <p>{{ $content['invite'] }}</p>
                    <b class="kad-name kad-big">{{ $event->name }}</b>
                @endif
            </section>
            @if ($event->cameraOpen() || $event->guestsMayView())
                <section class="kad-kamera">
                    <h2>{{ __($event->cameraOpen() ? 'jemput.camera' : 'jemput.album') }}</h2>
                    @if ($event->cameraOpen())<p>{{ __('jemput.camera.about', ['n' => $event->shots]) }}</p><a class="kad-choice kad-button kad-lebar" href="{{ $event->cameraUrl($rsvp?->firstTable()) }}@if ($rsvp)#{{ http_build_query(['name' => $rsvp->name]) }}@endif">{{ __('kamera.open') }}</a>@endif
                    @if ($event->guestsMayView())<a class="kad-choice kad-lebar" href="{{ route('kad.album', $event->slug) }}">{{ __('kamera.album') }}</a>@endif
                </section>
            @endif
            <section data-part="date" data-edit="names">
                <h2>{{ __('jemput.when') }}</h2>
                <b>{{ $content['day'] }}</b>
                @if ($hijri)<p>{{ $hijri }}</p>@endif
                @if ($content['time'])<p>{{ $content['time'] }}</p>@endif
                @if ($event->count_on && $content['at'] && ! $over)
                    <div class="kad-count mt-4" x-show="! begun" role="timer" aria-label="{{ __('kad.count') }}">
                        @foreach (['days', 'hours', 'minutes', 'seconds'] as $unit)<span><b x-text="left.{{ $unit }}">0</b>{{ __("kad.$unit") }}</span>@endforeach
                    </div>
                @endif
            </section>
            @if (isset($parts['map']))
                <section data-part="map" data-edit="place">
                    <h2>{{ __('kad.map') }}</h2>
                    @if ($event->venue)<b>{{ $event->venue }}</b>@endif
                    @if ($event->address)<p class="whitespace-pre-line">{{ $event->address }}</p>@endif
                    @if ($maps)<div class="kad-row">@foreach ($maps as $name => $url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="kad-choice">{{ $name }}</a>@endforeach</div>@endif
                </section>
            @endif
            @if ($content['programme'])
                <section data-edit="programme">
                    <h2>{{ __('kad.programme') }}</h2>
                    <ol class="kad-list kad-atur">@foreach ($content['programme'] as $row)<li><b>{{ $row['time'] }}</b><span>{{ $row['what'] }}</span></li>@endforeach</ol>
                </section>
            @endif
            @if ($drawn['gallery'])
                <section data-edit="gallery">
                    <h2>{{ __('jemput.gallery') }}</h2>
                    @if ($look['gallery_grid'] || count($drawn['gallery']) === 1)
                        <div class="kad-petak">@foreach ($drawn['gallery'] as $photo)<img src="{{ $photo['url'] }}" alt="{{ __('jemput.gallery.photo', ['n' => $loop->iteration]) }}" loading="lazy">@endforeach</div>
                    @else
                        <div class="kad-selak" x-data="{ at: 0, turn(by) { this.$refs.row.scrollBy({ left: by * this.$refs.row.clientWidth, behavior: 'smooth' }); } }">
                            <div x-ref="row" tabindex="0" role="group" aria-label="{{ __('jemput.gallery') }}" x-on:scroll.passive="at = Math.round($el.scrollLeft / $el.clientWidth)">@foreach ($drawn['gallery'] as $photo)<img src="{{ $photo['url'] }}" alt="{{ __('jemput.gallery.photo', ['n' => $loop->iteration]) }}" @unless ($loop->first) loading="lazy" @endunless>@endforeach</div>
                            <button type="button" x-show="at > 0" x-cloak x-on:click="turn(-1)" aria-label="{{ __('jemput.gallery.back') }}"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 4l-6 6 6 6"/></svg></button>
                            <button type="button" x-show="at < {{ count($drawn['gallery']) - 1 }}" x-on:click="turn(1)" aria-label="{{ __('jemput.gallery.next') }}"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M8 4l6 6-6 6"/></svg></button>
                            <p aria-hidden="true">@foreach ($drawn['gallery'] as $photo)<i x-bind:data-on="at === {{ $loop->index }}"></i>@endforeach</p>
                        </div>
                    @endif
                </section>
            @endif
            @if ($event->rsvp_on)<x-kad.rsvp data-edit="show" :by="$look['reply_by'] ? Carbon\CarbonImmutable::parse($look['reply_by'])->locale(app()->getLocale())->isoFormat('LL') : null" :$event :$rsvp :$problems :$input :$answered :$preview :$tables :$over />@endif
            @if ($event->wishes_on)
                <section data-part="wishes" data-edit="wishes">
                    <h2>{{ __('kad.wishes') }}</h2>
                    @if ($wishes->isEmpty())<p>{{ __('jemput.wishes.none') }}</p>@else
                        <ul class="kad-wishes">@foreach ($wishes as $wish)<li><b>{{ $wish->name }}</b><span>{{ $wish->wish }}</span></li>@endforeach</ul>
                    @endif
                    @if ($event->rsvp_on && ! $over)<button type="button" class="kad-choice kad-lebar" x-on:click="jump('rsvp')">{{ __('kad.write') }}</button>@endif
                </section>
            @endif
            @if ($coming)
                <section data-edit="wishes">
                    <h2>{{ __('jemput.counts') }}</h2>
                    <div class="kad-row kad-hadir"><span><b>{{ $coming['yes'] }}</b>{{ __('kad.yes') }}</span><span><b>{{ $coming['no'] }}</b>{{ __('kad.no') }}</span></div>
                </section>
            @endif
            @if ($event->gift_on && ($qr || $event->gift_account))
                <section data-part="gift" data-edit="show">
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
            @if ($scene)<div class="adegan-tamat kad-lukisan" data-huruf="{{ $drawn['font'] }}"><div class="adegan-tulis"><div class="kad-words"><h3><span>{{ __('jemput.end') }}</span></h3><p>{{ $event->name }}</p></div></div></div>@endif
            <p class="kad-kaki"><a href="{{ lroute('home') }}" @if ($preview) target="_top" @endif>{{ __('jemput.made', ['site' => config('site.name')]) }}</a></p>
            </div>
        </div>
        <nav class="kad-dock" data-p="dock" data-edit="show" style="--bilangan:{{ count($parts) }}" aria-label="{{ __('kad.sections') }}" x-bind:inert="! open">
            @foreach ($parts as $part => $path)<button type="button" x-on:click="jump('{{ $part }}')"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ __("jemput.dock.$part") }}</button>@endforeach
        </nav>
        @unless ($bare)
            @if ($drawn['opening'] !== 'adegan')
            <div class="kad-door" data-p="pintu" aria-hidden="true" @if ($drawn['motif']) style="--k-motif:{{ $drawn['motif'] }}" @endif><i></i></div>
            <div class="kad-door kad-door-right" data-p="pintu-kanan" aria-hidden="true" @if ($drawn['motif']) style="--k-motif:{{ $drawn['motif'] }}" @endif><i></i></div>
            @endif
            <button type="button" class="kad-seal" data-p="segel" data-edit="seal" x-on:click="unseal" x-bind:tabindex="open ? -1 : 0" @unless ($look['pulse']) data-tenang @endunless @if ($look['label'] === '') aria-label="{{ __('kad.open') }}" @endif>
                <x-kad.segel :seal="$drawn['seal']" :mark="$drawn['mark']" :initials="$content['initials']" :photo="$drawn['seal_photo']" :scene="$scene ? $catalog->scene($design)['seal'] : null" />
                @if ($look['label'] !== '' || $drawn['seal'] === 'tulisan')<span>{{ $look['label'] ?: __('kad.open') }}</span>@endif
            </button>
        @endunless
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
