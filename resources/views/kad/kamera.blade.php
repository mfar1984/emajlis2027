<x-kamera.laman :$event :title="__('camera.name')">
<main class="km-in" x-data="kamera(@js($setup))">
    @if ($open)
        @unless ($event->camera_only)<section class="km-gate" x-show="step === 'nama'">
            <div class="km-prints" aria-hidden="true">@foreach (['kecil-tabur', 'kecil-jamuan', 'kecil-akad'] as $photo)<img src="{{ asset("images/$photo.webp") }}" alt="">@endforeach</div>
            <div>
                @if ($table)<p class="km-mu">{{ __('jemput.table') }}: <b>{{ $table }}</b></p>@endif
                <h1>{{ $event->name }}</h1>
            </div>
            <p class="km-mu">{{ __('kamera.about', ['n' => $event->shots]) }} {{ __($event->album_view === 'private' ? 'kamera.seen.hosts' : 'kamera.seen.guests') }}@if ($event->hall_display) {{ __('kamera.seen.screen') }}@endif</p>
            <form x-on:submit.prevent="enter">
                <label>{{ __('jemput.your.name') }}<input type="text" x-model="name" maxlength="80" autocomplete="name" enterkeyhint="go" required></label>
                <button class="km-btn">{{ __('kamera.open') }}</button>
            </form>
            <p class="km-sm km-mu"><a class="underline" href="{{ lroute('polisi-privasi') }}#guests" target="_blank">{{ __('agree.guest') }}</a></p>
            @if ($preview)<p class="km-sm km-mu">{{ __('kamera.say.preview') }}</p>@endif
            @if (! $preview && $event->guestsMayView())<a class="km-btn km-line" href="{{ route('kad.album', $event->slug) }}">{{ __('kamera.album') }}</a>@endif
        </section>@endunless

        <section x-show="step === 'kamera'" x-cloak>
            <header class="km-top">
                <div><b>{{ $event->name }}</b>@if ($event->camera_only)<button type="button" class="km-siapa" x-on:click="$refs.siapa.showModal()" x-text="name || @js(__('gambar.sign'))">{{ __('gambar.sign') }}</button>@else<span class="km-sm km-mu"><span x-text="name"></span>@if ($table), {{ $table }}@endif</span>@endif</div>
                <p class="km-film" role="status"><b x-text="left"></b>{{ __('kamera.say.left') }}</p>
            </header>
            <div class="km-view" x-bind:class="panel && 'km-kecil'">
                <video x-ref="video" playsinline muted autoplay x-show="live" x-bind:data-tone="tone" x-bind:data-flip="! back" aria-label="{{ __('kamera.viewfinder') }}"></video>
                <canvas x-ref="kesan" x-show="live && painted" x-bind:data-tone="tone" x-bind:data-flip="! back" aria-hidden="true"></canvas>
                <div class="km-cap" x-ref="cap" x-show="live" aria-hidden="true"></div>
                <i x-ref="flash"></i>
                <div class="km-mod" role="group" aria-label="{{ __('booth.mode') }}" x-show="live && left && ! running">
                    <button type="button" x-on:click="booth = false" x-bind:aria-pressed="! booth" x-bind:disabled="busy">{{ __('booth.one') }}</button>
                    <button type="button" x-on:click="booth = true" x-bind:aria-pressed="booth" x-bind:disabled="busy">{{ __('booth.name') }}</button>
                </div>
                <div class="km-kira" x-show="running" x-cloak><template x-if="count > 0"><b :key="count" x-text="count" role="status"></b></template><p aria-hidden="true">@foreach (range(1, 4) as $n)<i x-bind:data-siap="taken >= {{ $n }}"></i>@endforeach</p></div>
                <button type="button" class="km-cantik" x-show="retouch && left && ! running" x-on:click="panel = ! panel" x-bind:aria-expanded="panel" aria-controls="cantik"><x-kamera.ikon name="cantik" />{{ __('kamera.retouch') }}</button>
                <button type="button" class="km-flip" x-show="live && ! running" x-on:click="flip" aria-label="{{ __('kamera.flip') }}"><x-kamera.ikon name="flip" /></button>
                <div class="km-msg" x-show="blocked && left"><p>{{ __('kamera.say.blocked') }}</p></div>
                <div class="km-msg" x-show="! left"><p><b>{{ __('kamera.say.none') }}</b></p><p class="km-mu">{{ __('kamera.thanks') }}</p></div>
            </div>
            <div class="km-panel" id="cantik" x-show="retouch && panel">
                <div class="km-tones" role="group" aria-label="{{ __('kamera.retouch') }}">
                    @foreach (['off', 'natural', 'cute'] as $level)<button type="button" x-on:click="setLevel('{{ $level }}')" x-bind:aria-pressed="level === '{{ $level }}'">{{ __("kamera.retouch.$level") }}</button>@endforeach
                </div>
                <div class="km-laras">
                    @foreach (['smoothing', 'glow', 'cheeks', 'lips', 'eyes', 'blur'] as $part)<label>{{ __("kamera.retouch.$part") }}<input type="range" min="0" max="100" x-bind:value="look.{{ $part }}" x-on:input="tune('{{ $part }}', $event.target.value)"></label>@endforeach
                </div>
                <p class="km-sm km-mu" role="status" x-text="effectNote"></p>
            </div>
            <div class="km-tones" role="group" aria-label="{{ __('album.tone') }}" x-show="tones.length > 1 && ! panel">
                @foreach ($setup['tones'] as $tone)<button type="button" x-on:click="choose('{{ $tone }}')" x-bind:aria-pressed="tone === '{{ $tone }}'">{{ __("tone.$tone") }}</button>@endforeach
            </div>
            <div class="km-keys">
                @if ($event->voice_on)<button type="button" class="km-key" x-show="canRecord" x-on:click="openVoice" x-bind:disabled="! voiceLeft"><x-kamera.ikon name="mic" />{{ __('kamera.voice') }}</button>
                <span x-show="! canRecord"></span>@else<span></span>@endif
                <button type="button" class="km-shot" x-show="! blocked" x-on:click="shoot" x-bind:disabled="! live || busy || ! left" x-bind:data-henti="running" x-bind:aria-label="running ? @js(__('booth.stop')) : booth ? @js(__('booth.start')) : @js(__('kamera.shoot'))"></button>
                <label class="km-shot" x-show="blocked" x-bind:aria-disabled="busy || ! left"><input type="file" accept="image/*" capture="environment" x-on:change="pick" x-bind:disabled="busy || ! left" aria-label="{{ __('kamera.shoot') }}"></label>
                @if (! $preview && $event->guestsMayView())<a class="km-key" href="{{ route('kad.album', $event->slug) }}"><x-kamera.ikon name="album" />{{ __('urus.tab.urus.album') }}</a>@else<span></span>@endif
            </div>
            <p class="km-say km-warn" role="status" x-show="closing" x-text="closing"></p>
            <p class="km-say" role="status" x-bind:class="note && 'km-warn'" x-text="note || (booth && ! running && ! roll.length ? @js(__('booth.about')) : status)"></p>
            @if ($frame)<button type="button" class="km-kongsi-baru" x-show="roll.length" x-on:click="$dispatch('kongsi', { ...roll[0] })"><x-kamera.ikon name="share" />{{ __('kongsi.last') }}</button>@endif
            <div class="km-roll" x-show="roll.length">
                <template x-for="shot in roll" :key="shot.key"><button type="button" x-bind:data-state="shot.state" x-on:click="view = shot; $refs.besar.showModal()" aria-label="{{ __('kamera.see') }}"><img x-bind:src="shot.url" x-bind:data-tone="shot.tone" alt=""></button></template>
            </div>
            @if ($event->camera_only)<p class="km-sm km-mu km-nota">{{ __($event->album_view === 'private' ? 'kamera.seen.hosts' : 'kamera.seen.guests') }}@if ($event->hall_display) {{ __('kamera.seen.screen') }}@endif <a class="underline" href="{{ lroute('polisi-privasi') }}#guests" target="_blank">{{ __('agree.guest') }}</a></p>@endif
        </section>

        <section class="km-tamat" x-show="step === 'tutup'" x-cloak>
            <h1>{{ $event->name }}</h1>
            <p>{{ __('kamera.after') }}</p>
            <p class="km-say" role="status" x-text="note || status"></p>
            @if (! $preview && $event->guestsMayView())<a class="km-btn" href="{{ route('kad.album', $event->slug) }}">{{ __('kamera.album') }}</a>@endif
            @unless ($event->camera_only)<a class="km-btn km-line" href="{{ $event->url() }}">{{ __('kamera.card') }}</a>@endunless
        </section>

        <dialog class="km-big" x-ref="besar" aria-label="{{ __('kamera.see') }}">
            <button type="button" class="km-x" x-on:click="$refs.besar.close()" aria-label="{{ __('urus.close') }}"><x-kamera.ikon name="x" /></button>
            <div class="km-cetak" x-bind:style="view?.cap && `aspect-ratio:${view.ratio};width:min(100%, ${view.ratio * 100}dvh)`">
                <img x-bind:src="view?.url" x-bind:data-tone="view?.tone" alt="">
                <template x-if="view?.cap"><img class="km-cap-gambar" x-bind:src="view.cap" x-bind:style="view.place" alt=""></template>
            </div>
            @if ($frame)<div class="km-bar"><button type="button" class="km-btn" x-on:click="$dispatch('kongsi', { ...view })"><x-kamera.ikon name="share" />{{ __('kongsi.title') }}</button></div>@endif
        </dialog>

        @if ($frame)<x-kamera.kongsi :$frame />@endif

        @if ($event->camera_only)<dialog class="km-sheet" x-ref="siapa" aria-labelledby="tajuk-siapa">
            <h2 id="tajuk-siapa">{{ __('gambar.sign') }}</h2>
            <p class="km-mu">{{ __('gambar.sign.about') }}</p>
            <form class="km-form" x-on:submit.prevent="sign(); $refs.siapa.close()">
                <input type="text" x-model="name" maxlength="80" autocomplete="name" enterkeyhint="done" aria-label="{{ __('jemput.your.name') }}">
                <button class="km-btn">{{ __('urus.save') }}</button>
            </form>
        </dialog>@endif

        @if ($event->voice_on)<dialog class="km-sheet" x-ref="suara" x-on:close="recording && discard()" aria-labelledby="tajuk-suara">
            <button type="button" class="km-x" x-on:click="discard(); $refs.suara.close()" aria-label="{{ __('urus.close') }}"><x-kamera.ikon name="x" /></button>
            <h2 id="tajuk-suara">{{ __('kamera.voice.title') }}</h2>
            <p class="km-mu">{{ __('kamera.voice.about', ['n' => $setup['seconds']]) }}</p>
            <p class="km-time" x-text="`0:${String(time).padStart(2, '0')}`"></p>
            <button type="button" class="km-mic" x-show="! sound" x-on:click="record" x-bind:aria-pressed="recording" x-bind:aria-label="recording ? @js(__('kamera.voice.stop')) : @js(__('kamera.voice.start'))"><x-kamera.ikon name="mic" x-show="! recording" /><x-kamera.ikon name="stop" x-show="recording" /></button>
            <template x-if="sound"><div>
                <audio controls x-bind:src="sound"></audio>
                <button type="button" class="km-btn mt-4" x-on:click="sendVoice">{{ __('kamera.voice.send') }}</button>
                <button type="button" class="km-btn km-line mt-3" x-on:click="discard">{{ __('kamera.voice.again') }}</button>
            </div></template>
        </dialog>@endif
    @else
        <section class="km-gate">
            <h1>{{ $event->name }}</h1>
            <p>{{ match ($event->cameraState()) {
                'undated' => __('kamera.undated'),
                'before' => __('kamera.before', ['date' => $event->cameraTime('opens')]),
                default => __('kamera.after'),
            } }}</p>
            <p class="km-say" role="status" x-text="note || status"></p>
            @if ($event->guestsMayView())<a class="km-btn" href="{{ route('kad.album', $event->slug) }}">{{ __('kamera.album') }}</a>@endif
            @unless ($event->camera_only)<a class="km-btn km-line" href="{{ $event->url() }}">{{ __('kamera.card') }}</a>@endunless
        </section>
    @endif
</main>
</x-kamera.laman>
