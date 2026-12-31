@props(['qr'])
@inject('catalog', 'App\Support\CardCatalog')
@php
    $designs = $catalog->only(config('site.card_designs'))->whereNotNull('art');
    $samples = collect(config('site.cards'))->map(fn ($preset, $event) => $catalog->sample($event, $designs[$preset['design']] ?? $designs->first()));
    $first = $samples->first();
@endphp
<style>{!! $catalog->css($designs) !!}</style>
<section id="card" class="kad" x-data="kad(@js($samples->values()), {}, @js($catalog->looks($designs)))" data-design="{{ $first['design'] }}" x-bind:data-design="design">
    <div class="kad-motif" aria-hidden="true"></div>
    <div class="petals" data-shape="petal" data-hidup aria-hidden="true">@for ($i = 0; $i < 12; $i++)<i style="--n:{{ $i }};left:{{ ($i * 37 + 5) % 100 }}%"></i>@endfor</div>
    <div class="wrap kad-grid">
        <div data-rise class="kad-text">
            <h2 class="t-2">{{ __('kad.title') }}</h2>
            <p class="t-lead mt-5 max-w-[30em]">{{ __('kad.body') }}</p>
            <div class="mt-7 flex flex-wrap gap-2" role="group" aria-label="{{ __('events.label') }}">
                @foreach ($samples->keys() as $event)
                    <button type="button" class="pill" x-on:click="show({{ $loop->index }})" x-bind:aria-pressed="at === {{ $loop->index }} ? 'true' : 'false'" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ __("events.$event") }}</button>
                @endforeach
            </div>
        </div>

        <x-marketing.kad-phone :samples="$samples" :designs="$designs" :qr="$qr" />

        <div data-rise class="kad-designs">
            <h3 class="t-3">{{ __('kad.choose') }}</h3>
            <div role="group" aria-label="{{ __('kad.choose') }}">
                @foreach ($designs as $name => $design)
                    <button type="button" data-design="{{ $name }}" x-on:click="dress('{{ $name }}')" x-bind:aria-pressed="design === '{{ $name }}' ? 'true' : 'false'" aria-pressed="{{ $name === $first['design'] ? 'true' : 'false' }}">
                        <span class="kad-mini" aria-hidden="true"><img src="{{ $design['thumb'] }}" alt="" loading="lazy" width="480" height="888"></span>{{ $catalog->name($design) }}
                    </button>
                @endforeach
            </div>
            <a href="{{ lroute('kad-digital') }}" class="btn kad-all">{{ __('shop.all', ['count' => $catalog->all()->count()]) }}</a>
            <ul>@foreach ([1, 2, 3] as $n)<li><x-marketing.tick class="mt-1 !text-current" />{{ __("kad.point$n") }}</li>@endforeach</ul>
        </div>
    </div>
</section>
