<article id="hall-screen" data-rise class="tile lift bg-cocoa text-white md:col-span-6 lg:col-span-7">
    <x-marketing.tile-text name="wall" class="text-white/80" />
    <div class="wall" data-play aria-hidden="true">
        <div class="wall-screen">
            @foreach (['ramai' => 'Mak Teh', 'tangan' => 'Hafiz', 'lampu' => 'Jia Wen'] as $image => $guest)
                <figure style="--n:{{ $loop->index }}"><img src="{{ asset("images/$image.webp") }}" alt="" loading="lazy"><figcaption>{{ __('features.wall.from', ['name' => $guest]) }}</figcaption></figure>
            @endforeach
        </div>
        <div class="wall-crowd">@for ($i = 0; $i < 9; $i++)<i style="--n:{{ $i }}"></i>@endfor</div>
    </div>
</article>
