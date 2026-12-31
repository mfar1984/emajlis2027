@php
    $edit = $event->may('album', true);
    $locale = app()->getLocale();
    $at = $event->localStart()?->locale($locale);
    $until = $event->albumUntil()?->locale($locale)->isoFormat('LL');
    $file = fn ($media, string $more = '') => lroute('urus.album.fail', ['event' => $event, 'media' => $media]).$more;
    $rows = collect(($shots ?? $voices)->items())->map(fn ($media) => [
        'id' => $media->id, 'kind' => $media->kind, 'url' => $file($media), 'v' => $media->turned(), 'guest' => $media->guest, 'table' => $media->table_label, 'original' => $media->untoned !== null,
        'starred' => $media->starred_at !== null, 'hidden' => $media->hidden_at !== null,
        'when' => $media->created_at->setTimezone(config('admin.timezone'))->locale($locale)->isoFormat('D MMM, LT'),
    ])->values();
@endphp
<x-customer.dash :title="__('urus.tab.urus.album')" :event="$event" at="urus.album">
        <div class="d-in" x-data="album(@js($rows), { token: @js(csrf_token()) })">
        <div class="d-hd d-alb">
            <h1 class="d-h1">{{ __('urus.tab.urus.album') }}</h1>
            <div class="d-row">
                @if ($any && $edit)<button type="button" class="d-btn" x-on:click="$refs.kamera.showModal()"><x-customer.icon name="cam" />{{ __('album.settings') }}</button>@endif
                @if ($any)<a class="d-btn d-tel" href="{{ lroute('urus.kad-qr', ['event' => $event]) }}"><x-customer.icon name="print" />{{ __($event->camera_only ? 'gambar.print' : 'menu.table') }}</a>@endif
                @if ($any)<button type="button" class="d-btn d-pri" x-on:click="$refs.muat.showModal()"><x-customer.icon name="down" />{{ __('album.download') }}</button>@endif
            </div>
        </div>

        <x-customer.album-ends :$event />

        @if (! $any && $event->album_deleted_at)
            <div class="d-ban"><span>{{ __($event->camera_only ? 'album.deleted.camera' : 'album.deleted', ['date' => $event->album_deleted_at->setTimezone(config('admin.timezone'))->locale($locale)->isoFormat('LL')]) }}</span></div>
        @elseif (! $any)
            <div class="d-pair">
                <div class="d-cam">
                    <div class="d-lens" aria-hidden="true"><img src="{{ asset('images/kecil-lampu.webp') }}" alt=""><i></i></div>
                    <div>
                        <h2>{{ match (true) {
                            $event->cameraOpen() => __('album.open.now'),
                            ! $at => __('kamera.undated'),
                            $event->cameraState() === 'closed' => __('album.none'),
                            default => __('kamera.before', ['date' => $event->cameraTime('opens')]),
                        } }}</h2>
                        <p>{{ __('album.about') }} {{ $until ? __('urus.album.until', ['date' => $until]) : __('urus.album.days', ['n' => $event->album_days]) }}</p>
                        <div class="d-row"><a class="d-btn" href="{{ lroute('urus.cuba-kamera', ['event' => $event]) }}" target="_blank"><x-customer.icon name="cam" />{{ __('album.try') }}</a><a class="d-btn" href="{{ lroute('urus.kad-qr', ['event' => $event]) }}"><x-customer.icon name="print" />{{ __($event->camera_only ? 'gambar.print' : 'menu.table') }}</a></div>
                    </div>
                </div>
                <x-customer.camera-hours :$event />
                @if ($edit)<section class="d-box"><h2 class="d-h2">{{ __('album.settings') }}</h2><div class="d-mt"><x-customer.camera-settings :$event /></div></section>@endif
            </div>
        @endif

        @if ($any)<x-customer.camera-hours :$event class="d-jarak" />@endif

        @if ($any && App\Support\Recap::offered($event) && $event->may('video'))<a class="d-li d-tile d-vid" href="{{ lroute('urus.video', ['event' => $event]) }}"><x-customer.icon name="play" /><span><b>{{ __('video.title') }}</b><small>{{ __('video.more') }}</small></span><x-customer.icon name="go" /></a>@endif

        @if ($any || $counts['greetings'])
            <nav class="d-chips {{ $any ? '' : 'd-mt' }}" aria-label="{{ __('urus.tab.urus.album') }}">
                @foreach ($counts as $name => $n)<a href="{{ lroute('urus.album', ['event' => $event, ...$name === 'photos' ? [] : ['show' => $name]]) }}" @if ($tab === $name) aria-current="page" @endif>{{ __("album.tab.$name") }} <span>{{ $n }}</span></a>@endforeach
            </nav>
            @if ($event->album_review && $tab === 'photos' && $counts['hidden'])<p class="d-ban"><span>{{ trans_choice('album.review.waiting', $counts['hidden'], ['n' => $counts['hidden']]) }}</span><a class="d-btn" href="{{ lroute('urus.album', ['event' => $event, 'show' => 'hidden']) }}">{{ __('album.review.open') }}</a></p>@endif
        @endif

        @if ($shots?->isNotEmpty())
            <div class="d-shots">
                @foreach ($shots as $shot)
                    <button type="button" x-show="of({{ $shot->id }})" x-bind:data-hidden="of({{ $shot->id }})?.hidden" x-on:click="open({{ $shot->id }})" aria-label="{{ __('album.by', ['name' => $shot->guest ?? '']) }}">
                        @if ($shot->kind === 'photo')<img src="{{ $file($shot, '?small=1&v='.$shot->turned()) }}" x-bind:src="picture(of({{ $shot->id }}), true)" alt="" loading="lazy">@else<span class="d-nopic"><x-customer.icon :name="$shot->kind === 'voice' ? 'mic' : 'play'" /></span>@endif
                        @if ($shot->table_label)<i>{{ $shot->table_label }}</i>@endif
                        <x-customer.icon name="heart" x-show="of({{ $shot->id }})?.starred" :x-cloak="! $shot->starred_at" />
                    </button>
                @endforeach
            </div>
            <x-customer.pages :rows="$shots" />
        @elseif ($shots && $any)
            <p class="d-nil">{{ __("album.empty.$tab") }}</p>
        @endif

        @if ($tab === 'greetings')
            <div class="d-pair">
                @if ($event->voice_on || $voices->total())<section class="d-box">
                    <h2 class="d-h2">{{ __('album.voices') }}</h2>
                    @forelse ($voices as $voice)
                        <div class="d-voice" x-show="of({{ $voice->id }})" x-bind:data-hidden="of({{ $voice->id }})?.hidden">
                            <div><b>{{ $voice->guest }}</b> <span class="d-mu d-sm">{{ implode(', ', array_filter([$voice->table_label, "0:".sprintf('%02d', $voice->seconds)])) }}</span></div>
                            <audio controls preload="none" src="{{ $file($voice) }}"></audio>
                            @if ($edit)<button type="button" class="d-ib" x-bind:aria-pressed="of({{ $voice->id }})?.starred" x-on:click="mark('starred', of({{ $voice->id }}))" aria-label="{{ __('album.star') }}"><x-customer.icon name="heart" /></button>
                            <button type="button" class="d-lk d-rd" x-on:click="remove(of({{ $voice->id }}))" x-text="sure === {{ $voice->id }} ? @js(__('album.sure')) : @js(__('album.delete'))">{{ __('album.delete') }}</button>@endif
                        </div>
                    @empty
                        <p class="d-mu d-mt">{{ __('album.voices.none') }}</p>
                    @endforelse
                    <x-customer.pages :rows="$voices" />
                </section>@endif
                <section class="d-box">
                    <h2 class="d-h2">{{ __('album.wishes') }}</h2>
                    @forelse ($wishes as $wish)<div class="d-li"><span class="d-av">{{ Str::upper(Str::substr((string) $wish->name, 0, 1)) }}</span><span><b>{{ $wish->name }}</b><small>{{ $wish->wish }}</small></span></div>@empty<p class="d-mu d-mt">{{ __('album.wishes.none') }}</p>@endforelse
                    <x-customer.pages :rows="$wishes" />
                </section>
            </div>
        @endif

        @if ($any)
            <p class="d-mu d-sm d-mt">{{ __('urus.album.until', ['date' => $until]) }} {{ __('album.size', ['n' => number_format($size, 1)]) }}</p>
            @if ($edit)<dialog class="d-sheet" x-ref="kamera" x-on:click.self="$el.close()" aria-labelledby="tajuk-kamera" @if ($errors->any() && ! $errors->hasAny(['from', 'until'])) x-init="$el.showModal()" @endif>
                <button type="button" class="d-ib d-close" x-on:click="$refs.kamera.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
                <h2 id="tajuk-kamera">{{ __('album.settings') }}</h2>
                <div class="d-mt"><x-customer.camera-settings :$event /></div>
            </dialog>@endif
            <dialog class="d-sheet" x-ref="muat" x-on:click.self="$el.close()" aria-labelledby="tajuk-muat">
                <button type="button" class="d-ib d-close" x-on:click="$refs.muat.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
                <h2 id="tajuk-muat">{{ __('album.download') }}</h2>
                <p class="d-mu">{{ __('album.download.about') }}</p>
                @foreach (['semua' => null, 'asal' => 'plain', ...$counts['starred'] ? ['kegemaran' => 'starred'] : []] as $name => $what)
                    <a class="d-li" href="{{ lroute('urus.album.zip', ['event' => $event, ...$what ? ['only' => $what] : []]) }}"><x-customer.icon name="down" /><span><b>{{ __("album.zip.$name") }}</b><small>{{ __("album.zip.$name.about") }}</small></span></a>
                @endforeach
            </dialog>
            <dialog class="km-big" x-ref="papar" x-on:keydown="key" aria-label="{{ __('kamera.see') }}">
                <button type="button" class="km-x" x-on:click="$refs.papar.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
                <template x-if="now && now.kind === 'photo'"><img x-bind:src="picture(now)" x-bind:alt="now.guest"></template>
                <template x-if="now && now.kind === 'video'"><video x-bind:src="now.url" controls playsinline></video></template>
                <template x-if="now && now.kind === 'voice'"><audio x-bind:src="now.url" controls></audio></template>
                <div class="d-look">
                    <p><b x-text="now?.guest"></b> <span x-text="[now?.table, now?.when].filter(Boolean).join(', ')"></span><span class="km-warn" role="alert" x-show="failed">{{ __('album.error') }}</span></p>
                    <div>
                        <button type="button" x-on:click="go(at - 1)" aria-label="{{ __('album.previous') }}"><x-customer.icon name="back" /></button>
                        @if ($edit)<button type="button" x-bind:aria-pressed="now?.starred" x-on:click="mark('starred')"><x-customer.icon name="heart" />{{ __('album.star') }}</button>
                        <button type="button" x-on:click="mark('hidden')"><x-customer.icon name="eye" /><span x-text="now?.hidden ? @js(__('album.show')) : @js(__('album.hide'))"></span></button>@endif
                        @if ($edit)<button type="button" x-show="now?.kind === 'photo'" x-on:click="rotate()" x-bind:disabled="turning"><x-customer.icon name="turn" />{{ __('album.turn') }}</button>@endif
                        <a x-bind:href="`${now?.url}?download=1`"><x-customer.icon name="down" />{{ __('album.save') }}</a>
                        <a x-show="now?.original" x-bind:href="`${now?.url}?download=1&plain=1`"><x-customer.icon name="down" />{{ __('tone.plain') }}</a>
                        @if ($edit)<button type="button" x-on:click="remove()" x-bind:class="sure && 'km-warn'"><x-customer.icon name="bin" /><span x-text="sure ? @js(__('album.sure')) : @js(__('album.delete'))"></span></button>@endif
                        <button type="button" x-on:click="go(at + 1)" aria-label="{{ __('album.next') }}"><x-customer.icon name="go" /></button>
                    </div>
                </div>
            </dialog>
        @endif
    </div>
</x-customer.dash>
