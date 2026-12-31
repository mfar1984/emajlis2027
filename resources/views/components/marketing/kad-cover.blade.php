@props(['samples', 'card' => null, 'live' => false, 'moving' => false, 'designs' => [], 'drawn' => null, 'scene' => false])
{{-- Muka depan kad. Kad dengan depan.webp memakai lukisan itu; yang lain memakai gambar tuan rumah dalam bingkai. --}}
{{-- "scene": gambarnya dilukis oleh x-kad.adegan di belakang kad, jadi hanya tulisan di sini. "designs" ialah kad lain yang boleh ditukar di laman utama. --}}
{{-- "drawn" ialah pilihan rupa tuan rumah (CardLook::draw), hanya pada kad sebenar. --}}
@php($first = $samples->first())
@php($art = $card['art'] ?? null)
@php($motion = $moving ? ($card['motion'] ?? null) : null)
@php($reveal = $motion['tulisan'] ?? null)
<header {{ $attributes->class(['kad-cover', 'kad-lukisan' => $art]) }} data-huruf="{{ $drawn['font'] ?? $card['font'] ?? 'klasik' }}" @if ($reveal && ! $art) data-tulis="{{ $reveal }}" @endif>
    @if ($art)
        @if ($designs)
            @foreach ($designs as $name => $design)<img src="{{ $design['art'] }}" alt="" width="400" height="740" loading="lazy" x-show="design === '{{ $name }}' && ! looks[design].scene" @if ($scene || ! $loop->first) x-cloak @endif>@endforeach
        @elseif ($scene)
        @elseif ($drawn)
            @unless ($drawn['look']['whole'])<x-kad.latar :design="$card" :$drawn />@endunless
        @elseif ($motion)
            <x-marketing.kad-gerak :motion="$motion" />
        @else
        <img src="{{ $live ? $art : ($card['thumb'] ?? $art) }}" alt="" width="400" height="740" @unless ($live) loading="lazy" @endunless>
        @endif
        <div class="adegan-tulis"><div class="kad-words" @if ($reveal) data-tulis="{{ $reveal }}" @endif>
            <small @if ($live) x-text="card.kind" @endif>{{ $first['kind'] }}</small>
            @if ($motion || $scene || $designs)
                @php($lines = explode("\n", $first['stacked']))
                <h3>@for ($i = 0; $i < 3; $i++)<span style="--n:{{ $i }}" x-text="card.stacked.split('\n')[{{ $i }}] ?? ''">{{ $lines[$i] ?? '' }}</span>@endfor</h3>
            @else
                <h3 @if ($live) x-text="card.stacked" @endif>{{ $first['stacked'] }}</h3>
            @endif
            <p @if ($live) x-text="card.date" @endif>{{ $first['date'] }}</p>
        </div></div>
    @else
        @if ($drawn)
            @unless ($drawn['look']['whole'])<x-kad.latar :design="$card" :$drawn />@endunless
        @elseif ($motion)<x-marketing.kad-gerak :motion="$motion" />@endif
        <small @if ($live) x-text="card.kind" @endif>{{ $first['kind'] }}</small>
        <div class="kad-photo">
            {{-- Kad pelanggan memakai gambar mereka sendiri, atau huruf pertama nama sehingga gambar dimuat naik. --}}
            @if (array_key_exists('photo', $first))
                @if ($first['photo'])<img src="{{ $first['photo'] }}" alt="">@else<b class="kad-huruf">{{ $first['initials'] }}</b>@endif
            @else
            @foreach (($live ? $samples : $samples->take(1))->unique('image')->values() as $sample)<img src="{{ asset("images/kecil-{$sample['image']}.webp") }}" alt="" loading="lazy" style="object-position:{{ $sample['focus'] }}" @if ($live) x-show="card.image === '{{ $sample['image'] }}'" @endif @if (! $loop->first) x-cloak @endif>@endforeach
            @endif
        </div>
        <h3 @if ($live) x-text="card.name" @endif>{{ $first['name'] }}</h3>
        <p @if ($live) x-text="card.date" @endif>{{ $first['date'] }}</p>
    @endif
    @if ($live)<svg class="kad-cue" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M4 7l6 6 6-6"/></svg>@endif
</header>
