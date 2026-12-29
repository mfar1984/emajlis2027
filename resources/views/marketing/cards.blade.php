@inject('catalog', 'App\Support\CardCatalog')
@php($chevron = '<svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5L6 8l3.5-3.5"/></svg>')
@php($basic = config('site.plans.basic.price'))
<x-layouts.marketing :title="__('shop.title')" :description="__('shop.description', ['count' => $cards->count(), 'min' => $cards->min('price'), 'max' => $cards->max('price')])">
    <x-slot:head><style>{!! $catalog->css($cards) !!}</style></x-slot:head>
    <div x-data="shop">
        <section class="shop-top">
            <div class="motif-songket" aria-hidden="true"></div>
            <div class="wrap">
                <div>
                    <h1 class="t-2">{{ __('shop.title') }}</h1>
                    <p class="t-lead mt-4 mb-7 max-w-[29em]">{{ __('shop.body', ['min' => $cards->min('price'), 'max' => $cards->max('price')]) }}</p>
                    <label class="shop-search">
                        <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9.5" cy="9.5" r="6.5"/><path d="M14.5 14.5L20 20"/></svg>
                        <input type="search" x-model.debounce.150ms="find" aria-label="{{ __('shop.search') }}" placeholder="{{ __('shop.placeholder') }}">
                    </label>
                </div>
                <div class="shop-fan" aria-hidden="true">
                    @foreach ($catalog->only(config('site.card_showcase')) as $card)
                        <x-marketing.kad-thumb :card="$card" :samples="collect([$catalog->sample($card['events'][0], $card)])" style="--condong:{{ ($loop->index - 2) * 9 }}deg;--geser:{{ $loop->index - 2 }};--turun:{{ -abs($loop->index - 2) * 1.1 }}rem;z-index:{{ 5 - abs($loop->index - 2) }};animation-delay:{{ abs($loop->index - 2) * 90 }}ms" />
                    @endforeach
                </div>
            </div>
        </section>

        <section class="wrap pt-8 pb-24">
            <div class="offer">
                <img src="{{ asset('images/kecil-merenjis.webp') }}" alt="">
                <div>
                    <h2 class="t-3">{{ __('offer.title', ['camera' => __('camera.name')]) }}</h2>
                    <p class="mt-1 max-w-[38em] text-white/85">{{ __('offer.body') }}</p>
                </div>
                <button type="button" class="switch" role="switch" aria-checked="false" x-bind:aria-checked="camera ? 'true' : 'false'" x-on:click="camera = ! camera"><i></i><span>{{ __('offer.with', ['camera' => __('camera.name'), 'price' => $basic]) }}</span></button>
            </div>

            <div class="shop-bar">
                <div class="shop-themes" x-ref="themes" role="group" aria-label="{{ __('shop.theme') }}">
                    @foreach (['' => __('shop.every'), ...$catalog->themes()] as $key => $theme)
                        <button type="button" class="pill" value="{{ $key }}" x-on:click="theme = '{{ $key }}'" x-bind:aria-pressed="theme === '{{ $key }}' ? 'true' : 'false'" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $theme }}</button>
                    @endforeach
                </div>
                <div class="shop-pick">
                    <select x-ref="events" x-model="event" aria-label="{{ __('menu.events') }}">
                        <option value="">{{ __('shop.events') }}</option>
                        @foreach (config('site.occasions') as $group => $of)<optgroup label="{{ __("occasions.$group") }}">@foreach (array_keys($of['items']) as $occasion)<option value="{{ $occasion }}">{{ __("occasions.$occasion") }}</option>@endforeach</optgroup>@endforeach
                    </select>{!! $chevron !!}
                </div>
                <div class="shop-pick">
                    <select x-model="sort" aria-label="{{ __('shop.sort') }}">
                        <option value="">{{ __('shop.sort.picks') }}</option>
                        <option value="murah">{{ __('shop.sort.low') }}</option>
                        <option value="mahal">{{ __('shop.sort.high') }}</option>
                    </select>{!! $chevron !!}
                </div>
            </div>

            <h2 class="mt-5 mb-5 text-muted" role="status"><span x-text="count">{{ $cards->count() }}</span> {{ __('shop.count') }}</h2>
            <div class="shop-grid" x-ref="grid">
                @foreach ($cards as $card)<x-marketing.kad-tile :card="$card" />@endforeach
            </div>
            <x-marketing.camera-only class="mt-14" x-show="count > 0" />
            <div x-show="count === 0" x-cloak class="grid justify-items-start gap-4 py-12">
                <h2 class="t-3">{{ __('shop.none') }}</h2>
                <button type="button" class="btn btn-secondary" x-on:click="reset">{{ __('shop.reset') }}</button>
            </div>
        </section>
    </div>
</x-layouts.marketing>
