@props(['qr'])
@php($events = array_filter(config('site.events'), fn ($event) => $event['tab'] ?? true))
@php($first = array_key_first($events))
<section data-hero x-data="stage({{ count($events) }})" x-bind:data-step="step" data-step="5" class="hero mood">
    <div class="petals" x-bind:data-shape="shape" data-shape="{{ $events[$first]['shape'] }}" aria-hidden="true">@for ($i = 0; $i < 16; $i++)<i style="--n:{{ $i }};left:{{ ($i * 37 + 4) % 100 }}%"></i>@endfor</div>

    <div class="wrap relative grid items-center gap-x-[4vw] gap-y-7 pt-7 pb-6 lg:min-h-[min(700px,calc(100svh-240px))] lg:content-center lg:grid-cols-[minmax(0,1fr)_minmax(0,1.06fr)] lg:pt-10 lg:pb-8">
        <div class="lg:self-end">
            <p class="t-small flex items-center gap-2.5 font-semibold text-terra-deep"><x-marketing.flower class="size-5 text-gold" />{{ __('hero.badge') }}</p>
            <h1 class="t-1 mt-3 lg:mt-5">{{ __('hero.title') }}</h1>
            <p class="t-lead mt-4 font-semibold lg:mt-6">{{ __('hero.lead') }}</p>
            <p class="t-body mt-2.5 max-w-[33em] text-muted max-lg:hidden">{{ __('hero.body') }}</p>
            <div class="mt-5 flex flex-wrap gap-3 lg:mt-8">
                <a href="{{ lroute('tempah', ['package' => 'basic']) }}" class="btn btn-primary max-sm:w-full">{{ __('hero.cta', ['price' => config('site.plans.basic.price')]) }}</a>
                <a href="#demo" class="btn btn-secondary max-sm:hidden">{{ __('hero.try') }}</a>
            </div>
        </div>

        <div class="stage lg:col-start-2 lg:row-span-2 lg:row-start-1" role="img" aria-label="{{ __('hero.scene') }}">
            <div class="arch stage-arch">
                @foreach ($events as $event)<img alt="" style="object-position:{{ $event['focus'] }}" @if ($loop->first) src="{{ asset("images/{$event['main']}.webp") }}" fetchpriority="high" @else data-src="{{ asset("images/{$event['main']}.webp") }}" @endif x-bind:data-on="at === {{ $loop->index }} ? 'true' : 'false'" data-on="{{ $loop->first ? 'true' : 'false' }}">@endforeach
            </div>
            <div class="print stage-side">
                @foreach ($events as $event)<img alt="" @if ($loop->first) src="{{ asset("images/kecil-{$event['side']}.webp") }}" @else data-src="{{ asset("images/kecil-{$event['side']}.webp") }}" @endif x-bind:data-on="at === {{ $loop->index }} ? 'true' : 'false'" data-on="{{ $loop->first ? 'true' : 'false' }}">@endforeach
            </div>
            <div class="stage-card">
                @foreach ($events as $key => $event)<div x-bind:data-on="at === {{ $loop->index }} ? 'true' : 'false'" data-on="{{ $loop->first ? 'true' : 'false' }}"><b class="font-serif">{{ __("events.$key.card") }}</b><span>{{ __("events.$key.date") }}</span></div>@endforeach
                <x-marketing.qr :qr="$qr" />
                <small>{{ __('card.scan') }}</small>
            </div>
            <div class="print stage-shot">
                @foreach ($events as $event)<img alt="" @if ($loop->first) src="{{ asset("images/kecil-{$event['shot']}.webp") }}" @else data-src="{{ asset("images/kecil-{$event['shot']}.webp") }}" @endif x-bind:data-on="at === {{ $loop->index }} ? 'true' : 'false'" data-on="{{ $loop->first ? 'true' : 'false' }}">@endforeach
            </div>
            <div class="handset stage-phone">
                <div>
                    <div class="stage-cam">
                        @foreach ($events as $event)<img alt="" @if ($loop->first) src="{{ asset("images/kecil-{$event['shot']}.webp") }}" @else data-src="{{ asset("images/kecil-{$event['shot']}.webp") }}" @endif x-bind:data-on="at === {{ $loop->index }} ? 'true' : 'false'" data-on="{{ $loop->first ? 'true' : 'false' }}">@endforeach
                        <i></i>
                    </div>
                    <span class="shutter"></span>
                    <div class="stage-scan"><div><x-marketing.qr :qr="$qr" /></div><span>{{ __('phone.scan') }}</span><span class="stage-ok">{{ __('phone.found') }}</span></div>
                </div>
            </div>
        </div>

        <ul class="t-small flex flex-wrap gap-x-6 gap-y-2 font-medium lg:row-start-2 lg:self-start">
            @foreach (['hero.tick1', 'hero.tick2', 'hero.tick3'] as $tick)<li class="flex items-center gap-2"><x-marketing.tick />{{ __($tick) }}</li>@endforeach
        </ul>
    </div>

    <div class="wrap relative flex items-start gap-3 pb-14 lg:pb-16">
        <div class="tabs" role="group" aria-label="{{ __('events.label') }}">
            @foreach ($events as $key => $event)
                <button type="button" x-on:click="choose({{ $loop->index }})" x-bind:aria-pressed="at === {{ $loop->index }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" data-accent="{{ $event['accent'] }}" data-soft="{{ $event['soft'] }}" data-shape="{{ $event['shape'] }}">
                    <img src="{{ asset("images/kecil-{$event['main']}.webp") }}" alt="" style="object-position:{{ $event['focus'] }}"><span><b>{{ __("events.$key") }}</b><small>{{ __("events.$key.line") }}</small></span>
                </button>
            @endforeach
        </div>
        <button type="button" x-show="ready" x-cloak x-on:click="toggle" x-bind:aria-label="playing ? $el.dataset.pause : $el.dataset.play" data-pause="{{ __('hero.pause') }}" data-play="{{ __('hero.play') }}" class="icon-btn mt-[29px] shrink-0 max-xl:mt-[39px]">
            <svg width="16" height="16" fill="currentColor" aria-hidden="true"><path x-show="playing" d="M3 2h3.5v12H3zM9.5 2H13v12H9.5z"/><path x-show="! playing" d="M4 2l10 6-10 6z"/></svg>
        </button>
    </div>
</section>
