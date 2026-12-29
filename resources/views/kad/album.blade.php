@php($file = fn ($photo, string $more = '') => route('kad.gambar', [$event->slug, $photo->id]).$more)
<x-kamera.laman :$event :title="__('urus.tab.urus.album')">
@if ($photos?->isNotEmpty())
    <main class="km-in km-wide" x-data="album(@js($photos->map(fn ($photo) => ['id' => $photo->id, 'src' => $file($photo), 'guest' => $photo->guest])->values()))">
        <header class="km-top"><div><b>{{ $event->name }}</b></div>@if ($event->cameraOpen())<a class="km-btn km-line" style="width: auto; min-height: 44px" href="{{ $event->cameraUrl() }}">{{ __('kad.dock.camera') }}</a>@endif</header>
        <div class="km-grid">
            @foreach ($photos as $photo)<button type="button" x-on:click="open({{ $photo->id }})" aria-label="{{ $photo->guest ? __('album.by', ['name' => $photo->guest]) : __('kamera.see') }}"><img src="{{ $file($photo, '?small=1') }}" alt="" loading="lazy"></button>@endforeach
        </div>
        @if ($photos->hasPages())<nav class="km-pages">@if ($photos->previousPageUrl())<a class="km-btn km-line" href="{{ $photos->previousPageUrl() }}">{{ __('album.newer') }}</a>@endif @if ($photos->hasMorePages())<a class="km-btn km-line" href="{{ $photos->nextPageUrl() }}">{{ __('album.older') }}</a>@endif</nav>@endif
        <dialog class="km-big" x-ref="papar" x-on:keydown="key" aria-label="{{ __('kamera.see') }}">
            <button type="button" class="km-x" x-on:click="$refs.papar.close()" aria-label="{{ __('urus.close') }}"><x-kamera.ikon name="x" /></button>
            <img x-bind:src="now?.src" x-bind:alt="now?.guest">
            <div class="km-bar">
                <button type="button" class="km-ib" x-on:click="go(at - 1)" aria-label="{{ __('album.previous') }}"><x-kamera.ikon name="back" /></button>
                <p x-text="now?.guest"></p>
                @if ($frame)<button type="button" class="km-ib" x-on:click="$dispatch('kongsi', { url: `${now.src}?share=1` })" aria-label="{{ __('kongsi.title') }}"><x-kamera.ikon name="share" /></button>@endif
                <a class="km-ib" x-bind:href="`${now?.src}?download=1`" aria-label="{{ __('album.download.one') }}"><x-kamera.ikon name="down" /></a>
                <button type="button" class="km-ib" x-on:click="go(at + 1)" aria-label="{{ __('album.next') }}"><x-kamera.ikon name="go" /></button>
            </div>
        </dialog>
        @if ($frame)<x-kamera.kongsi :$frame />@endif
    </main>
@else
    <main class="km-in">
        <section class="km-gate">
            <h1>{{ $event->name }}</h1>
            <p>{{ match (true) {
                $open => __('album.guest.empty'),
                $event->album_view === 'later' && $event->album_at?->isFuture() => __('album.guest.later', ['date' => $event->album_at->setTimezone(config('admin.timezone'))->locale(app()->getLocale())->isoFormat('LLL')]),
                default => __('album.guest.closed'),
            } }}</p>
            @if ($event->cameraOpen())<a class="km-btn" href="{{ $event->cameraUrl() }}">{{ __('kamera.open') }}</a>@endif
            @unless ($event->camera_only)<a class="km-btn km-line" href="{{ $event->url() }}">{{ __('kamera.card') }}</a>@endunless
        </section>
    </main>
@endif
</x-kamera.laman>
