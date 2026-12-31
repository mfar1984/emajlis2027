@props(['samples', 'qr', 'card' => null, 'designs' => []])
{{-- Kad yang boleh dibuka, di dalam x-data="kad(...)". Tiada data dihantar: RSVP dan ucapan kekal dalam pelayar pelawat. --}}
@inject('catalog', 'App\Support\CardCatalog')
@php
    $first = $samples->first();
    // Halaman kad menunjukkan satu rekaan; laman utama membolehkannya ditukar.
    $set = $card ? [$card['slug'] => $card] : collect($designs)->all();
    $now = $card ?? $set[$first['design']] ?? reset($set);
    $looks = $catalog->looks($set);
    $icons = [
        'date' => 'M3 5h14v12H3zM3 9h14M7 3v4M13 3v4',
        'map' => 'M10 18s6-5.2 6-10A6 6 0 0 0 4 8c0 4.8 6 10 6 10zM10 10.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z',
        'rsvp' => 'M3 5h14v10H3zM3 5l7 6 7-6',
        'gift' => 'M3 8h14v9H3zM2 5h16v3H2zM10 5v12M10 5C8 1 4 3 6 5M10 5c2-4 6-2 4 0',
        'camera' => 'M3 6.5h3L7.5 4h5L14 6.5h3V16H3zM10 14a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
    ];
@endphp
<div {{ $attributes->merge(['class' => 'kad-phone']) }} x-ref="phone" data-bukaan="{{ $looks[$now['slug']]['opening'] }}" x-bind:data-bukaan="looks[design].opening" @if ($now['art']) data-lukisan @endif>
    <div class="handset">
        <div class="kad-screen" x-bind:data-open="open ? 'true' : 'false'" data-open="true" @if ($now['scene']) data-adegan="{{ $now['slug'] }}" @endif x-bind:data-adegan="looks[design].scene ? design : null">
            @foreach (array_filter($set, fn (array $each) => (bool) $each['scene']) as $slug => $each)<template x-if="near && design === '{{ $slug }}'"><x-kad.adegan :card="$each" /></template>@endforeach
            <div class="kad-paper" x-ref="paper" tabindex="0" role="region" aria-label="{{ __('kad.sample') }}" x-bind:inert="! open">
                <x-marketing.kad-cover :samples="$samples" :card="$now" :designs="$card ? [] : $set" :scene="(bool) $now['scene']" live moving x-bind:data-huruf="looks[design].font" />
                <section>
                    <p x-text="card.host">{{ $first['host'] }}</p>
                    <b class="kad-name" x-text="card.by">{{ $first['by'] }}</b>
                    <p x-text="card.invite">{{ $first['invite'] }}</p>
                    <b class="kad-name kad-big" x-text="card.name">{{ $first['name'] }}</b>
                </section>
                <section data-part="date">
                    <h4>{{ __('kad.count') }}</h4>
                    <div class="kad-count" aria-hidden="true">
                        @foreach (['days', 'hours', 'minutes', 'seconds'] as $unit)<span><b x-text="left.{{ $unit }}">0</b>{{ __("kad.$unit") }}</span>@endforeach
                    </div>
                </section>
                <section>
                    <h4>{{ __('kad.programme') }}</h4>
                    <ol class="kad-list">
                        @foreach ($first['programme'] as $i => $row)<li><b x-text="card.programme[{{ $i }}].time">{{ $row['time'] }}</b><span x-text="card.programme[{{ $i }}].what">{{ $row['what'] }}</span></li>@endforeach
                    </ol>
                </section>
                <section data-part="map">
                    <h4>{{ __('kad.map') }}</h4>
                    <svg class="kad-map" viewBox="0 0 280 130" fill="none" aria-hidden="true"><path class="kad-road" d="M-10 96C60 70 90 110 150 78S240 40 290 52M88-10c8 50-14 90 6 150M196-10c-12 46 22 84 6 150M-10 34c50 10 96-14 150-4s80 0 150-18"/><path class="kad-pin" d="M150 80s17-17 17-32a17 17 0 0 0-34 0c0 15 17 32 17 32z"/><circle cx="150" cy="48" r="6.5" fill="#fff"/></svg>
                    <b x-text="card.venue">{{ $first['venue'] }}</b>
                    <p x-text="card.place">{{ $first['place'] }}</p>
                </section>
                <section data-part="rsvp" x-data="rsvp">
                    <h4>RSVP</h4>
                    <p>{{ __('kad.ask') }}</p>
                    <div class="kad-row">
                        <button type="button" class="kad-choice" aria-pressed="true" x-bind:aria-pressed="coming ? 'true' : 'false'" x-on:click="answer(true)">{{ __('kad.yes') }}</button>
                        <button type="button" class="kad-choice" aria-pressed="false" x-bind:aria-pressed="coming ? 'false' : 'true'" x-on:click="answer(false)">{{ __('kad.no') }}</button>
                    </div>
                    <div class="kad-guests" x-show="coming">
                        <span>{{ __('kad.guests') }}</span>
                        <button type="button" x-on:click="change(-1)" aria-label="{{ __('kad.less') }}">&minus;</button>
                        <b aria-live="polite" x-text="guests">2</b>
                        <button type="button" x-on:click="change(1)" aria-label="{{ __('kad.more') }}">+</button>
                    </div>
                    <button type="button" class="kad-button" x-on:click="sent = true"><span role="status" x-text="sent ? '{{ __('kad.sent') }}' : '{{ __('kad.send') }}'">{{ __('kad.send') }}</span></button>
                </section>
                <section>
                    <h4>{{ __('kad.wishes') }}</h4>
                    <ul class="kad-wishes">
                        <template x-for="wish in wishes"><li><b>{{ __('kad.you') }}</b><span x-text="wish"></span></li></template>
                        @foreach (['Mak Teh', 'Jia Wen'] as $i => $guest)<li><b>{{ $guest }}</b><span>{{ __('kad.wish'.($i + 1)) }}</span></li>@endforeach
                    </ul>
                    <form class="kad-form" x-on:submit.prevent="wish">
                        <input type="text" x-model="draft" maxlength="80" aria-label="{{ __('kad.write') }}" placeholder="{{ __('kad.write') }}">
                        <button type="submit" class="kad-button">{{ __('kad.post') }}</button>
                    </form>
                </section>
                <section data-part="gift">
                    <h4>{{ __('kad.gift') }}</h4>
                    <div class="kad-qr"><x-marketing.qr :qr="$qr" /></div>
                    <p>{{ __('features.kaut.sample') }}</p>
                    <b class="font-mono font-medium">0000 1234 5678</b>
                </section>
                <section data-part="camera" class="kad-day">
                    <h4>{{ __('kad.day') }}</h4>
                    <p>{{ __('kad.day.body') }}</p>
                    <a href="{{ lroute('home') }}#demo" class="kad-button">{{ __('hero.try') }}</a>
                </section>
                <footer class="adegan-tamat kad-lukisan" data-huruf="{{ $now['font'] }}" x-bind:data-huruf="looks[design].font"><div class="adegan-tulis"><div class="kad-words"><h3><span>{{ __('jemput.end') }}</span></h3><p x-text="card.name">{{ $first['name'] }}</p></div></div></footer>
            </div>
            <nav class="kad-dock" aria-label="{{ __('kad.sections') }}" x-bind:inert="! open">
                @foreach ($icons as $part => $path)<button type="button" x-on:click="jump('{{ $part }}')"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ __("kad.dock.$part") }}</button>@endforeach
            </nav>
            @unless ($now['opening'] === 'terus')
            <div class="kad-door" aria-hidden="true"><i></i></div>
            <div class="kad-door kad-door-right" aria-hidden="true"><i></i></div>
            <button type="button" class="kad-seal" x-on:click="unseal" x-bind:tabindex="open ? -1 : 0">@foreach ($set as $slug => $each)<template x-if="design === '{{ $slug }}'"><x-kad.segel :seal="$each['seal']" :scene="$looks[$slug]['seal']" :mark="$each['mark']" :initials="$first['initials']" live="card.initials" :id="'kilat-'.$slug" /></template>@endforeach<span>{{ __('kad.open') }}</span></button>
            @endunless
        </div>
    </div>
</div>
