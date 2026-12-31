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
                <label>{{ __('jemput.your.name') }}<input type="text" x-model="name" x-on:input="taken = ''" x-bind:readonly="checking" x-bind:aria-invalid="Boolean(taken)" aria-describedby="nama-diguna" maxlength="80" autocomplete="name" enterkeyhint="go" required></label>
                <p class="km-sm km-warn" role="alert" id="nama-diguna" x-show="taken" x-cloak x-text="taken"></p>
                <button class="km-btn" x-bind:disabled="checking" x-text="checking ? @js(__('kamera.name.checking')) : @js(__('kamera.open'))">{{ __('kamera.open') }}</button>
                <button type="button" class="km-btn km-line" x-show="taken" x-cloak x-on:click="enter(true)">{{ __('kamera.name.mine') }}</button>
            </form>
            <p class="km-sm km-mu"><a class="underline" href="{{ lroute('polisi-privasi') }}#guests" target="_blank">{{ __('agree.guest') }}</a></p>
            @if ($preview)<p class="km-sm km-mu">{{ __('kamera.say.preview') }}</p>@endif
            @if (! $preview && $event->guestsMayView())<a class="km-btn km-line" href="{{ route('kad.album', $event->slug) }}">{{ __('kamera.album') }}</a>@endif
        </section>@endunless

        <section class="km-penuh" x-show="step === 'kamera'" x-cloak x-bind:data-panel="panel" x-bind:data-bersih="bare" x-on:click="touched" x-on:focusin="touched" x-on:keydown="touched" x-bind:data-cerah="lit && ! back" x-on:touchstart="pinching" x-on:touchmove="pinching" x-on:touchend="pinching" x-on:touchcancel="pinching">
            <div class="km-view">
                <video x-ref="video" playsinline muted autoplay x-show="live" x-bind:data-tone="tone" x-bind:data-flip="! back" x-bind:style="{ scale: digital }" aria-label="{{ __('kamera.viewfinder') }}"></video>
                <canvas x-ref="kesan" x-show="live && painted" x-bind:data-tone="tone" x-bind:data-flip="! back" x-bind:style="{ scale: digital }" aria-hidden="true"></canvas>
                <div class="km-bingkai" x-bind:data-baring="sideways" x-show="live && booth" aria-hidden="true"></div>
                <div class="km-cap" x-ref="cap" x-show="live" aria-hidden="true"></div>
                <i x-ref="flash"></i>
                <div class="km-msg" x-show="blocked && left"><p>{{ __('kamera.say.blocked') }}</p></div>
                <div class="km-msg" x-show="! left"><p><b>{{ __('kamera.say.none') }}</b></p><p>{{ __('kamera.thanks') }}</p></div>
            </div>

            <div class="km-cahaya" x-show="firing && ! back" x-cloak aria-hidden="true"></div>

            <header class="km-atas">
                <div class="km-siapa-di"><b>{{ $event->name }}</b>@if ($event->camera_only)<button type="button" class="km-siapa" x-on:click="$refs.siapa.showModal()" x-text="name || @js(__('gambar.sign'))">{{ __('gambar.sign') }}</button>@else<span><span x-text="name"></span>@if ($table), {{ $table }}@endif</span>@endif</div>
                <p class="km-baki" role="status"><b x-text="left"></b>{{ __('kamera.say.left') }}</p>
            </header>

            <div class="km-alat" x-show="! panel && ! running">
                <button type="button" x-show="retouch && left" x-on:click="panel = 'cantik'" aria-controls="cantik" x-bind:aria-expanded="panel === 'cantik'"><span><x-kamera.ikon name="cantik" /></span>{{ __('kamera.retouch') }}</button>
                <button type="button" x-show="tones.length > 1" x-on:click="panel = 'tona'" aria-controls="tona" x-bind:aria-expanded="panel === 'tona'" aria-label="{{ __('album.tone') }}"><span><x-kamera.ikon name="tone" /></span>{{ __('kamera.tone') }}</button>
                @if ($event->voice_on)<button type="button" x-show="canRecord" x-on:click="openVoice" x-bind:disabled="! voiceLeft"><span><x-kamera.ikon name="mic" /></span>{{ __('kamera.voice') }}</button>@endif
                @if (! $preview && $event->guestsMayView())<a href="{{ route('kad.album', $event->slug) }}"><span><x-kamera.ikon name="album" /></span>{{ __('urus.tab.urus.album') }}</a>@endif
            </div>

            <div class="km-zum" x-show="live && left && ! panel" x-bind:style="{ '--zum': slid }" x-on:touchstart.prevent x-on:pointerdown.prevent="slide" x-on:pointermove="slide" x-on:pointerup="grip = null" x-on:pointercancel="grip = null"
                x-on:keydown.up.prevent="zoomBy(1)" x-on:keydown.right.prevent="zoomBy(1)" x-on:keydown.down.prevent="zoomBy(-1)" x-on:keydown.left.prevent="zoomBy(-1)"
                role="slider" tabindex="0" aria-orientation="vertical" aria-label="{{ __('kamera.zoom') }}" x-bind:aria-valuemin="low" x-bind:aria-valuemax="top" x-bind:aria-valuenow="zoom" x-bind:aria-valuetext="zoomed" x-bind:data-seret="grip !== null">
                <x-kamera.ikon name="plus" /><div><b x-text="zoomed"></b></div><x-kamera.ikon name="minus" />
            </div>

            <div class="km-kira" x-show="running" x-cloak><template x-if="count > 0"><b :key="count" x-text="count" role="status"></b></template></div>

            <div class="km-tengah">
                @if ($setup['wish'])<div class="km-tanya" x-show="fresh && ! panel && ! running" x-cloak role="group" aria-label="{{ __('gambar.wish.title') }}">
                    <button type="button" x-on:click="write"><img x-bind:src="fresh?.url" x-bind:data-tone="fresh?.tone" alt=""><x-kamera.ikon name="wish" />{{ __('gambar.wish.ask') }}</button>
                    <button type="button" x-on:click="release()">{{ __('gambar.wish.skip') }}</button>
                </div>@endif
                <p class="km-pesan" x-show="remind && ! panel && ! running">@if ($event->camera_only){{ __($event->album_view === 'private' ? 'kamera.seen.hosts' : 'kamera.seen.guests') }}@if ($event->hall_display) {{ __('kamera.seen.screen') }}@endif <a class="underline" href="{{ lroute('polisi-privasi') }}#guests" target="_blank">{{ __('agree.guest') }}</a><br>@endif{{ __('kamera.touch') }}</p>
                <p class="km-pesan km-warn" role="status" x-show="closing && ! panel && ! running" x-text="closing"></p>
                <p class="km-pesan" role="status" x-show="message && ! panel && ! running" x-bind:class="note && 'km-warn'" x-text="message"></p>
                <div class="km-mod" role="group" aria-label="{{ __('booth.mode') }}" x-show="live && left && ! panel && ! running">
                    <button type="button" x-on:click="booth = false" x-bind:aria-pressed="! booth" x-bind:disabled="busy">{{ __('booth.one') }}</button>
                    <button type="button" x-on:click="booth = true" x-bind:aria-pressed="booth" x-bind:disabled="busy">{{ __('booth.name') }}</button>
                </div>
                <p class="km-titik" x-show="running" aria-hidden="true">@foreach (range(1, 4) as $n)<i x-bind:data-siap="taken >= {{ $n }}"></i>@endforeach</p>
            </div>

            <div class="km-panel" id="cantik" x-show="retouch && panel === 'cantik'" x-on:keydown.escape="panel = ''">
                <div class="km-laras">
                    @foreach ($parts = ['smoothing', 'glow', 'cheeks', 'lips', 'eyes', 'blur'] as $part)<label x-show="part === '{{ $part }}'">{{ __("kamera.retouch.$part") }}<input type="range" min="0" max="100" x-bind:value="look.{{ $part }}" x-on:input="tune('{{ $part }}', $event.target.value)"><output x-text="look.{{ $part }}"></output></label>@endforeach
                </div>
                <button type="button" class="km-tutup" x-on:click="panel = ''" aria-label="{{ __('urus.close') }}"><x-kamera.ikon name="x" /></button>
                <div class="km-tahap" role="group" aria-label="{{ __('kamera.retouch') }}">
                    @foreach (['off', 'natural', 'cute'] as $level)<button type="button" x-on:click="setLevel('{{ $level }}')" x-bind:aria-pressed="level === '{{ $level }}'">{{ __("kamera.retouch.$level") }}</button>@endforeach
                </div>
                <div class="km-bahagian" role="group" aria-label="{{ __('kamera.retouch.part') }}">
                    @foreach ($parts as $part)<button type="button" x-on:click="part = '{{ $part }}'; $el.scrollIntoView({ block: 'nearest', inline: 'center' })" x-bind:aria-pressed="part === '{{ $part }}'">{{ __("kamera.retouch.$part") }}</button>@endforeach
                </div>
                <p role="status" x-text="effectNote"></p>
            </div>
            <div class="km-panel km-panel-tona" id="tona" x-show="panel === 'tona'" x-on:keydown.escape="panel = ''">
                <div class="km-tahap" role="group" aria-label="{{ __('album.tone') }}">
                    @foreach ($setup['tones'] as $tone)<button type="button" x-on:click="choose('{{ $tone }}')" x-bind:aria-pressed="tone === '{{ $tone }}'">{{ __("tone.$tone") }}</button>@endforeach
                </div>
                <button type="button" class="km-tutup" x-on:click="panel = ''" aria-label="{{ __('urus.close') }}"><x-kamera.ikon name="x" /></button>
            </div>

            <div class="km-panel km-panel-tona km-panel-flash" id="flash" x-show="panel === 'flash'" x-on:keydown.escape="panel = ''">
                <div class="km-tahap" role="group" aria-label="{{ __('kamera.light') }}">
                    @foreach (['off', 'on', 'hold'] as $light)<button type="button" x-on:click="light = '{{ $light }}'" x-bind:aria-pressed="light === '{{ $light }}'">{{ __("kamera.light.$light") }}</button>@endforeach
                </div>
                <button type="button" class="km-tutup" x-on:click="panel = ''" aria-label="{{ __('urus.close') }}"><x-kamera.ikon name="x" /></button>
                <p role="status" x-text="lightNote"></p>
            </div>

            <div class="km-picu">
                <div>
                    <button type="button" class="km-akhir" x-show="roll.length && ! running" x-bind:data-state="roll[0]?.state" x-on:click="view = roll[0]; $refs.besar.showModal()" aria-label="{{ __($frame ? 'kongsi.last' : 'kamera.see') }}"><img x-bind:src="roll[0]?.url" x-bind:data-tone="roll[0]?.tone" alt="">{{ __($frame ? 'kamera.share' : 'kamera.last') }}</button>
                </div>
                <button type="button" class="km-shot" x-show="! blocked" x-on:click="shoot" x-bind:disabled="! live || busy || firing || ! left" x-bind:data-henti="running" x-bind:aria-label="running ? @js(__('booth.stop')) : booth ? @js(__('booth.start')) : @js(__('kamera.shoot'))"></button>
                <label class="km-shot" x-show="blocked" x-bind:aria-disabled="busy || ! left"><input type="file" accept="image/*" capture="environment" x-on:change="pick" x-bind:disabled="busy || ! left" aria-label="{{ __('kamera.shoot') }}"></label>
                <div class="km-kanan">
                    <button type="button" class="km-flip km-lampu" x-show="live && left && ! running" x-on:click="panel === 'flash' ? panel = '' : openLight()" x-bind:data-hidup="light !== 'off'" aria-controls="flash" x-bind:aria-expanded="panel === 'flash'" aria-label="{{ __('kamera.light') }}"><x-kamera.ikon name="flash" /></button>
                    <button type="button" class="km-flip" x-show="live && ! running" x-on:click="flip" aria-label="{{ __('kamera.flip') }}"><x-kamera.ikon name="flip" /></button>
                </div>
            </div>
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
            <div class="km-ruang"><div class="km-cetak" x-bind:style="view?.cap && `--nisbah:${view.ratio}`">
                <img x-bind:src="view?.url" x-bind:data-tone="view?.tone" alt="">
                <template x-if="view?.cap"><img class="km-cap-gambar" x-bind:src="view.cap" x-bind:style="view.place" alt=""></template>
            </div></div>
            <div class="km-bawah">
                <div class="km-roll" x-show="roll.length > 1">
                    <template x-for="shot in roll" :key="shot.key"><button type="button" x-bind:data-state="shot.state" x-bind:aria-pressed="view?.key === shot.key" x-on:click="view = shot" aria-label="{{ __('kamera.see') }}"><img x-bind:src="shot.url" x-bind:data-tone="shot.tone" alt=""></button></template>
                </div>
                @if ($frame)<button type="button" class="km-btn" x-on:click="$dispatch('kongsi', { ...view })"><x-kamera.ikon name="share" />{{ __('kongsi.title') }}</button>@endif
            </div>
        </dialog>

        @if ($frame)<x-kamera.kongsi :$frame />@endif

        @if ($event->camera_only)<dialog class="km-sheet" x-ref="siapa" x-on:close="unsign" aria-labelledby="tajuk-siapa">
            <h2 id="tajuk-siapa">{{ __('gambar.sign') }}</h2>
            <p class="km-mu">{{ __('gambar.sign.about') }}</p>
            <form class="km-form" x-on:submit.prevent="sign()">
                <input type="text" x-model="name" x-on:input="taken = ''" x-bind:readonly="checking" x-bind:aria-invalid="Boolean(taken)" aria-describedby="nama-diguna" maxlength="80" autocomplete="name" enterkeyhint="done" aria-label="{{ __('jemput.your.name') }}">
                <p class="km-sm km-warn" role="alert" id="nama-diguna" x-show="taken" x-cloak x-text="taken"></p>
                <button class="km-btn" x-bind:disabled="checking" x-text="checking ? @js(__('kamera.name.checking')) : @js(__('urus.save'))">{{ __('urus.save') }}</button>
                <button type="button" class="km-btn km-line" x-show="taken" x-cloak x-on:click="sign(true)">{{ __('kamera.name.mine') }}</button>
            </form>
            <p class="km-sm km-mu"><a class="underline" href="{{ lroute('polisi-privasi') }}#guests" target="_blank">{{ __('agree.guest') }}</a></p>
        </dialog>@endif

        @if ($setup['wish'])<dialog class="km-sheet" x-ref="ucapan" x-on:close="release()" aria-labelledby="tajuk-ucapan">
            <h2 id="tajuk-ucapan">{{ __('gambar.wish.title') }}</h2>
            <p class="km-mu">{{ __('gambar.wish.about') }}</p>
            <form class="km-form" x-on:submit.prevent="say()" x-on:input="linger()">
                <textarea x-model="wish" x-bind:readonly="checking" maxlength="{{ config('site.camera.wish') }}" rows="3" autofocus aria-label="{{ __('gambar.wish.write') }}" placeholder="{{ __('gambar.wish.write') }}"></textarea>
                {{-- Ucapan di skrin dewan berakhir dengan nama, jadi tetamu yang belum menulis nama ditanya di sini. --}}
                <template x-if="nameless"><input type="text" x-model="name" x-on:input="taken = ''" x-bind:readonly="checking" x-bind:aria-invalid="Boolean(taken)" x-bind:required="Boolean(wish.trim())" aria-describedby="nama-ucapan" maxlength="80" autocomplete="name" enterkeyhint="done" aria-label="{{ __('jemput.your.name') }}" placeholder="{{ __('jemput.your.name') }}"></template>
                <p class="km-sm km-warn" role="alert" id="nama-ucapan" x-show="taken" x-cloak x-text="taken"></p>
                <button class="km-btn" x-bind:disabled="checking" x-text="checking ? @js(__('kamera.name.checking')) : @js(__('gambar.wish.send'))">{{ __('gambar.wish.send') }}</button>
                <button type="button" class="km-btn km-line" x-show="taken" x-cloak x-on:click="say(true)">{{ __('kamera.name.mine') }}</button>
                <button type="button" class="km-btn km-line" x-on:click="release()">{{ __('gambar.wish.skip') }}</button>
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
