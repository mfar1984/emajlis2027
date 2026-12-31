@inject('catalog', 'App\Support\CardCatalog')
@php
    $name = $catalog->name($card);
    $samples = collect($card['events'])->map(fn ($event) => $catalog->sample($event, $card));
    $related = $catalog->related($card, 5);
    $basic = config('site.plans.basic.price');
@endphp
<x-layouts.marketing :title="$name.' ('.$card['code'].')'" :description="$catalog->story($card)" :image="$card['art'] ?? site_image('share')">
    <x-slot:head><style>{!! $catalog->css([$card, ...$related]) !!}.nav[data-solid='false']{color:{{ $card['colours']['text'] }}}</style></x-slot:head>
    <div x-data="offer({{ $card['price'] }}, { basic: {{ $basic }} })">
    <section class="kad card-page" x-data="kad(@js($samples->values()), @js(array_map(fn ($event) => array_search($event, $card['events'], true), $catalog->occasions($card))), @js($catalog->looks([$card])))" data-design="{{ $card['slug'] }}">
        <div class="kad-motif" aria-hidden="true"></div>
        <div class="petals" data-shape="petal" data-hidup aria-hidden="true">@for ($i = 0; $i < 12; $i++)<i style="--n:{{ $i }};left:{{ ($i * 37 + 5) % 100 }}%"></i>@endfor</div>
        <div class="wrap">
            <nav class="crumbs" aria-label="{{ __('shop.crumbs') }}"><a href="{{ lroute('kad-digital') }}">{{ __('nav.card') }}</a><span aria-hidden="true">/</span><a href="{{ lroute('kad-digital') }}?theme={{ $card['theme'] }}">{{ $catalog->themes()[$card['theme']] }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ $name }}</span></nav>
            <div class="card-grid">
                <x-marketing.kad-phone :samples="$samples" :card="$card" :qr="$qr" />
                <div class="max-w-[36rem]">
                    <h1 class="t-2">{{ $name }}</h1>
                    <p class="mt-2">{{ __('shop.code') }} {{ $card['code'] }}</p>
                    <p class="t-lead mt-4">{{ $catalog->story($card) }}</p>
                    @if ($samples->count() > 1)
                        <div class="mt-6 flex flex-wrap gap-2" role="group" aria-label="{{ __('events.label') }}">
                            @foreach ($card['events'] as $event)
                                <button type="button" class="pill" x-on:click="show({{ $loop->index }})" x-bind:aria-pressed="at === {{ $loop->index }} ? 'true' : 'false'" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ __("events.$event") }}</button>
                            @endforeach
                        </div>
                    @endif
                    <ul class="card-has mt-6">@foreach (['kad.count', 'kad.programme', 'shop.has.map', 'shop.has.rsvp', 'kad.wishes', 'kad.gift'] as $has)<li><x-marketing.tick class="mt-1 !text-current" />{{ __($has) }}</li>@endforeach</ul>

                    <div class="card-buy mt-7">
                        <button type="button" class="switch" role="switch" aria-checked="false" x-bind:aria-checked="plan ? 'true' : 'false'" x-on:click="plan = plan ? '' : 'basic'"><i></i><span>{{ __('offer.add', ['camera' => __('camera.name'), 'price' => $basic]) }}</span></button>
                        <x-marketing.sum :price="$card['price']" class="mt-5" />
                        <a href="{{ lroute('kad-digital.tempah', ['card' => $card['slug']]) }}" class="btn btn-primary mt-5 w-full">{{ __('shop.order.this') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="wrap py-20">
        <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <h2 class="t-2">{{ __('shop.related') }}</h2>
            <a href="{{ lroute('kad-digital') }}" class="btn btn-secondary">{{ __('shop.all', ['count' => $catalog->all()->count()]) }}</a>
        </div>
        <div class="shop-grid shop-related">@foreach ($related as $other)<x-marketing.kad-tile :card="$other" />@endforeach</div>
    </section>
    </div>
</x-layouts.marketing>
