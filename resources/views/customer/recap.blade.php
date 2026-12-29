@use('App\Notifications\Receipt')
{{-- Video ringkasan. Pratonton dan fail MP4 dilukis dalam pelayar oleh resources/js/ringkasan.js. --}}
@php($edit = $event->may('video', true))
<x-customer.dash :title="__('video.title')" :event="$event" at="urus.video">
    <x-slot:head>@vite('resources/css/huruf.css')</x-slot:head>
    <div class="d-in" x-data="ringkasan(@js($data))">
        <div class="d-hd"><div><h1 class="d-h1">{{ __('video.title') }}</h1><p x-text="demo ? @js(__('video.sampled')) : @js(__('video.about'))">{{ __('video.about') }}</p></div></div>
        <div class="d-video">
            <section class="d-tayang" x-bind:data-shape="shape">
                <div class="d-skrin">
                    <canvas x-ref="canvas" width="720" height="1280" x-on:click="play" role="img" aria-label="{{ __('video.title') }}"></canvas>
                    <p class="d-muat" x-show="! ready || (busy && ! part && ! playing)" role="status">{{ __('video.loading') }}</p>
                </div>
                <div class="d-main-video">
                    <button type="button" class="d-btn" x-on:click="play" x-bind:disabled="! ready || busy"><x-customer.icon name="play" x-show="! playing" /><x-customer.icon name="pause" x-show="playing" x-cloak /><span x-text="playing ? @js(__('video.pause')) : @js(__('video.play'))">{{ __('video.play') }}</span></button>
                    <input type="range" min="0" step="0.05" x-bind:max="length" x-bind:value="time" x-on:input="seek($el.value)" x-bind:disabled="! ready || busy" aria-label="{{ __('video.length') }}">
                    <span x-text="`${clock(time)} / ${clock(length)}`"></span>
                </div>
                <div role="alert">
                    @foreach (['song' => 'song.failed', 'few' => 'few', 'unsupported' => 'unsupported', 'failed' => 'failed'] as $error => $text)<p class="d-err" x-show="error === '{{ $error }}'" x-cloak>{{ __("video.$text") }}</p>@endforeach
                    <p class="d-err" x-show="unsaved" x-cloak>{{ __('video.unsaved') }}</p>
                    @error('video')<p class="d-err">{{ $message }}</p>@enderror
                </div>
                @if ($event->recap_on)
                    <div x-show="! demo" x-cloak>
                        <button type="button" class="d-btn d-pri d-wide" x-show="! part && ! link" x-on:click="make" x-bind:disabled="! ready || busy"><x-customer.icon name="down" />{{ __('video.make') }}</button>
                        <div x-show="part" class="d-bina">
                            <p role="status">{{ __('video.making') }}</p>
                            <progress max="1" x-bind:value="part"></progress>
                            <div class="d-row"><b x-text="`${Math.floor(part * 100)}%`"></b><button type="button" class="d-btn" x-on:click="halt">{{ __('video.stop') }}</button></div>
                        </div>
                        <div x-show="link" class="d-bina">
                            <p role="status"><b>{{ __('video.done') }}</b></p>
                            <div class="d-row"><a class="d-btn d-pri" x-bind:href="link" download="{{ $data['file'] }}.mp4"><x-customer.icon name="down" />{{ __('video.save') }}</a><button type="button" class="d-btn" x-show="shares" x-on:click="share"><x-customer.icon name="share" />{{ __('video.share') }}</button></div>
                        </div>
                        <p class="d-mu d-sm">{{ __('video.device') }}</p>
                    </div>
                @elseif (! $event->active)
                    <p class="d-ban"><span>{{ __('urus.unpaid') }}</span></p>
                @elseif (! $event->album_deleted_at && $price !== null)
                    <form method="post" action="{{ lroute('urus.video.beli', ['event' => $event]) }}" class="d-box">@csrf<p class="d-mu">{{ __('video.buy.about') }}</p><x-customer.code /><button class="d-btn d-pri d-wide d-mt">{{ __('video.buy', ['price' => Receipt::money($price * 100)]) }}</button></form>
                @endif
            </section>
            <fieldset class="d-vid-set" x-bind:disabled="part > 0" @disabled(! $edit)>
                <section class="d-box">
                    <div class="d-fm">
                        <label class="d-f">{{ __('video.song') }}<select x-model.number="song" @disabled(! $songs->count())><option value="">{{ __('video.nosong') }}</option>@foreach ($songs as $song)<option value="{{ $song->id }}" @selected($song->id === $data['saved']['song'])>{{ $song->title }}</option>@endforeach</select>@unless ($songs->count())<small>{{ __('video.song.empty') }}</small>@endunless</label>
                        <label class="d-f">{{ __('video.shape') }}<select x-model="shape">@foreach (App\Support\Recap::SHAPES as $shape)<option value="{{ $shape }}" @selected($shape === $data['saved']['shape'])>{{ __("video.$shape") }}</option>@endforeach</select></label>
                        <label class="d-f">{{ __('video.name') }}<input x-model.debounce.400ms="title" maxlength="60"></label>
                        <label class="d-f">{{ __('video.ending') }}<input x-model.debounce.400ms="ending" maxlength="80"></label>
                    </div>
                </section>
                <section class="d-box" x-show="! demo">
                    <div class="d-hd"><h2 class="d-h2">{{ __('video.photos') }} <span class="d-mu" x-text="photos.length"></span></h2><button type="button" class="d-btn" x-on:click="$refs.pilih.showModal()"><x-customer.icon name="plus" />{{ __('video.add') }}</button></div>
                    <div class="d-chips" role="group" aria-label="{{ __('video.auto') }}">
                        <span class="d-mu">{{ __('video.auto') }}</span>
                        @foreach (App\Support\Recap::SIZES as $size => $n)<button type="button" x-on:click="auto('{{ $size }}')" x-bind:disabled="busy">{{ __("video.$size") }} <span>{{ $n }}</span></button>@endforeach
                    </div>
                    <div class="d-shots d-vid-shots">
                        <template x-for="id in photos" x-bind:key="id"><button type="button" x-on:click="toggle(id)" x-bind:disabled="busy" aria-label="{{ __('video.remove') }}" title="{{ __('video.remove') }}"><img x-bind:src="thumb(id)" alt="" loading="lazy"><x-customer.icon name="x" /></button></template>
                    </div>
                </section>
            </fieldset>
        </div>
        <dialog class="d-sheet d-lebar" x-ref="pilih" x-on:click.self="$el.close()" aria-labelledby="tajuk-pilih">
            <button type="button" class="d-ib d-close" x-on:click="$refs.pilih.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
            <h2 id="tajuk-pilih">{{ __('video.pick') }}</h2>
            <p class="d-mu">{{ __('video.pick.about', ['n' => App\Support\Recap::MOST]) }}</p>
            <div class="d-shots d-vid-shots d-mt">
                <template x-for="id in choices.slice(0, rows)" x-bind:key="id"><button type="button" x-on:click="toggle(id)" x-bind:aria-pressed="has(id)" x-bind:disabled="busy || (! has(id) && photos.length >= {{ App\Support\Recap::MOST }})"><img x-bind:src="thumb(id)" alt="" loading="lazy"><x-customer.icon name="tick" /></button></template>
            </div>
            <div class="d-row d-vid-kaki"><button type="button" class="d-btn" x-show="rows < choices.length" x-on:click="rows += 90">{{ __('video.pick.more') }}</button><button type="button" class="d-btn d-pri" x-on:click="$refs.pilih.close()">{{ __('video.pick.done') }}</button></div>
        </dialog>
    </div>
</x-customer.dash>
