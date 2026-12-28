@props(['qr'])
<section id="features" class="relative isolate overflow-hidden py-20 lg:py-28">
    <x-marketing.backdrop motif="gerbang" :petals="10" />
    <div class="wrap">
        <h2 data-rise class="t-2 max-w-[15em]">{{ __('features.title') }}</h2>
        <div class="mt-12 grid gap-7 md:grid-cols-6 lg:mt-16 lg:grid-cols-12">
            <article data-rise class="tile lift bg-gold-soft md:col-span-6 lg:col-span-5" x-data="counter">
                <x-marketing.tile-text name="film" class="text-muted" />
                <button type="button" x-on:click="shoot" class="flex flex-1 items-end justify-between gap-6 p-7 text-left text-terra-deep" aria-label="{{ __('demo.shoot') }}">
                    <span class="reel font-serif" aria-hidden="true"><span x-bind:style="`transform:translateY(${(left - 15) * 100 / 16}%)`" style="transform:translateY(0)">@for ($n = 15; $n >= 0; $n--)<i>{{ $n }}</i>@endfor</span></span>
                    <span class="shutter !size-20" aria-hidden="true"></span>
                </button>
            </article>

            <article data-rise class="tile lift bg-white md:col-span-6 lg:col-span-7">
                <x-marketing.tile-text name="tone" class="text-muted" />
                <div class="tone-pair mt-7 flex-1" data-play>
                    <img src="{{ asset('images/tona-asal.webp') }}" alt="{{ __('compare.original') }}" loading="lazy">
                    <img src="{{ asset('images/tona-filem.webp') }}" alt="{{ __('compare.film') }}" loading="lazy">
                    <span class="chip left-5">{{ __('compare.film') }}</span><span class="chip right-5">{{ __('compare.original') }}</span>
                </div>
            </article>

            <x-marketing.wall />

            <article data-rise class="tile lift bg-blush md:col-span-3 lg:col-span-5">
                <x-marketing.tile-text name="voice" class="text-muted" />
                <div class="wave mt-auto h-44 px-7 pb-7" data-play aria-hidden="true">
                    @for ($i = 0; $i < 26; $i++)<i style="--h:{{ round(18 + abs(sin($i * 1.5) * cos($i * .47)) * 82) }}%;--d:{{ $i * -.13 }}s"></i>@endfor
                </div>
            </article>

            <article data-rise class="tile lift bg-white md:col-span-3 lg:col-span-6" x-data="queue">
                <x-marketing.tile-text name="offline" class="text-muted" />
                <div class="mt-auto grid gap-2 p-7">
                    @foreach (['akad', 'tangan', 'lampu'] as $i => $image)
                        <div class="flex items-center gap-3 rounded-xl bg-sand p-2 pr-4">
                            <img src="{{ asset("images/kecil-$image.webp") }}" alt="" loading="lazy" class="size-12 rounded-lg object-cover">
                            <span>{{ __('features.photo', ['n' => $i + 1]) }}</span>
                            <span class="ml-auto t-small" x-bind:class="sent > {{ $i }} ? 'font-semibold text-sage' : 'text-muted'" x-text="sent > {{ $i }} ? '{{ __('features.offline.sent') }}' : '{{ __('features.offline.wait') }}'">{{ __('features.offline.wait') }}</span>
                        </div>
                    @endforeach
                    <button type="button" class="btn btn-secondary btn-md mt-2" x-on:click="toggle" x-text="online ? '{{ __('features.offline.cut') }}' : '{{ __('features.offline.back') }}'">{{ __('features.offline.back') }}</button>
                </div>
            </article>

            <article id="gift" data-rise class="tile lift bg-white md:col-span-6 lg:col-span-6" x-data="copy('000012345678')">
                <x-marketing.tile-text name="kaut" class="text-muted" />
                <div class="mt-auto flex flex-wrap items-end gap-5 p-7">
                    <div class="w-28 shrink-0 rounded-xl bg-white p-3 shadow-2"><x-marketing.qr :qr="$qr" /></div>
                    <div class="grid gap-1"><span class="t-small text-muted">{{ __('features.kaut.sample') }}</span><b class="font-mono text-lg font-medium">0000 1234 5678</b><button type="button" class="btn btn-secondary btn-md mt-2" x-on:click="run" x-text="done ? '{{ __('features.kaut.copied') }}' : '{{ __('features.kaut.copy') }}'">{{ __('features.kaut.copy') }}</button></div>
                </div>
            </article>

            <article id="album" data-rise class="tile lift bg-sand md:col-span-6 lg:col-span-12 lg:min-h-[380px] lg:!flex-row lg:items-stretch" x-data="{ mode: 'live' }">
                <div class="flex flex-col lg:w-5/12">
                    <x-marketing.tile-text name="privacy" class="text-muted" />
                    <div class="mt-auto flex flex-wrap gap-2 p-7">
                        @foreach (['live', 'reveal', 'private'] as $mode)
                            <button type="button" class="pill" x-on:click="mode = '{{ $mode }}'" x-bind:aria-pressed="mode === '{{ $mode }}'" aria-pressed="{{ $mode === 'live' ? 'true' : 'false' }}">{{ __("features.privacy.$mode") }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="privacy" x-bind:data-mode="mode" data-mode="live">
                    @foreach (['merenjis', 'ramai', 'sarung', 'angpau', 'akad', 'tangan'] as $i => $image)
                        <img src="{{ asset("images/kecil-$image.webp") }}" alt="" loading="lazy" style="--d:{{ $i * 60 }}ms">
                    @endforeach
                    <p aria-live="polite">@foreach (['live', 'reveal', 'private'] as $mode)<span x-show="mode === '{{ $mode }}'" @if ($mode !== 'live') x-cloak @endif>{{ __("features.privacy.$mode.body") }}</span>@endforeach</p>
                </div>
            </article>
        </div>
    </div>
</section>
