@props(['event'])
{{--
    Pemilih lokasi: cari nama, tampal pautan Google Maps, atau ketik peta. Titiknya disimpan dalam medan "pin".
    Boleh diletakkan dalam mana-mana borang dengan medan "venue" dan "address", yang diisi hanya jika masih kosong.
--}}
<div {{ $attributes->merge(['class' => 'd-w d-pin']) }} x-data="tempat(@js(['pin' => $event->pin, 'url' => lroute('urus.kad.tempat', ['event' => $event]), 'tiles' => config('site.map.tiles'), 'text' => ['tap' => __('lokasi.tap'), 'set' => __('lokasi.set'), 'near' => __('lokasi.near'), 'view' => __('lokasi.view'), 'moved' => __('lokasi.moved'), 'pin' => __('lokasi.pin'), 'busy' => __('lokasi.error.busy'), 'map' => __('lokasi.error.map')]]))">
    <input type="hidden" name="pin" value="{{ $event->pin }}" x-ref="pin">
    <label class="d-f" for="cari-lokasi">{{ __('lokasi.label') }}</label>
    <p class="d-hint" id="nota-lokasi">{{ __('lokasi.hint') }}</p>
    {{-- Kotak ini tiada nama, supaya apa yang dicari tidak disimpan bersama kad. --}}
    <div class="d-pin-cari">
        <input class="d-q" id="cari-lokasi" type="text" inputmode="search" enterkeyhint="search" maxlength="3000" autocomplete="off" placeholder="{{ __('lokasi.find') }}" aria-describedby="nota-lokasi" x-model="sought" x-on:input.stop x-on:change.stop x-on:paste="pasted" x-on:keydown.enter.prevent="find">
        <button type="button" class="d-btn" x-on:click="find" x-bind:disabled="busy"><x-customer.icon name="find" /><span x-text="busy ? @js(__('lokasi.finding')) : @js(__('lokasi.go'))">{{ __('lokasi.go') }}</span></button>
    </div>
    <span class="d-err" role="alert" x-text="wrong"></span>
    <span class="d-err" data-ralat="pin"></span>
    <div class="d-pin-hasil" x-show="places.length" x-cloak>
        <p class="d-hint">{{ __('lokasi.pick') }}</p>
        <template x-for="place in places" x-bind:key="place.pin + place.name"><button type="button" x-on:click="choose(place)"><b x-text="place.name"></b><small x-text="place.about"></small></button></template>
    </div>
    <div class="d-pin-peta" x-ref="map" role="region" aria-label="{{ __('lokasi.map') }}"></div>
    <div class="d-pin-nota">
        <p role="status" x-bind:data-semak="doubt" x-text="note">{{ __($event->pin ? 'lokasi.set' : 'lokasi.tap') }}</p>
        <button type="button" class="d-btn d-pri" x-show="draft" x-cloak x-on:click="choose({ pin: draft })">{{ __('lokasi.use') }}</button>
        <div class="d-row" x-show="pin && ! draft" @unless ($event->pin) x-cloak @endunless><a class="d-lk" target="_blank" rel="noopener noreferrer" x-bind:href="`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(pin ?? '')}`">{{ __('lokasi.test') }}</a><button type="button" class="d-lk d-rd" x-on:click="clear">{{ __('lokasi.remove') }}</button></div>
    </div>
</div>
