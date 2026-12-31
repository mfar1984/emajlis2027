@props(['seal' => null, 'mark' => null, 'initials', 'photo' => null, 'id' => 'kilat', 'live' => false, 'scene' => null])
{{-- "live" ialah ungkapan Alpine bagi singkatan nama yang boleh berubah di pelayar. --}}
{{-- Bentuk di tengah kad yang tertutup. Warnanya datang daripada --e-isi dan --e-tulis, jadi Studio memakai bentuk yang sama. --}}
@php($fit = fn (int $most) => min(1, round($most / 10 / max(1, mb_strlen($initials)), 3)))
@if ($seal === 'adegan')
    <i class="adegan-segel" aria-hidden="true"><img src="{{ $scene }}" alt="">@if ($mark)<svg viewBox="0 0 24 24" class="kad-ikon"><path d="{{ App\Support\CardLook::MARKS[$mark] }}"/></svg>@else<span style="--muat:{{ $fit(50) }}" @if ($live) x-text="{{ $live }}" @endif>{{ $initials }}</span>@endif</i>
@elseif ($seal === null || $seal === 'bulat')
    <b aria-hidden="true" @if ($live || $mark || mb_strlen($initials) > 5) style="--muat:{{ $fit(58) }}" @endif>@if ($mark)<svg viewBox="0 0 24 24" class="kad-ikon"><path d="{{ App\Support\CardLook::MARKS[$mark] }}"/></svg>@elseif ($live)<span x-text="{{ $live }}">{{ $initials }}</span>@else{{ $initials }}@endif</b>
@elseif ($seal !== 'tulisan')
    <i class="kad-emb" data-segel="{{ $seal }}" aria-hidden="true">
        <svg viewBox="0 0 100 100" class="kad-asas">
            @switch($seal)
                @case('lilin')
                    <defs><radialGradient id="{{ $id }}" cx=".36" cy=".3" r=".8"><stop stop-color="#fff" stop-opacity=".38"/><stop offset=".5" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-opacity=".32"/></radialGradient></defs>
                    <path d="{{ App\Support\CardLook::outline('lilin') }}"/><path d="{{ App\Support\CardLook::outline('lilin') }}" style="fill:url(#{{ $id }})"/>
                    <circle cx="50" cy="50.8" r="32" style="fill:none;stroke:rgb(255 255 255/.3);stroke-width:1.4"/><circle cx="50" cy="50" r="32" style="fill:rgb(0 0 0/.1);stroke:rgb(0 0 0/.28);stroke-width:1.4"/>
                    @break
                @case('bunga')
                    <path d="{{ App\Support\CardLook::outline('bunga') }}"/><path class="kad-tepi" d="{{ App\Support\CardLook::outline('bunga') }}" transform="translate(6 6) scale(.88)"/>
                    @break
                @case('hati')
                    <path d="{{ App\Support\CardLook::outline('hati') }}"/><path class="kad-tepi" d="{{ App\Support\CardLook::outline('hati') }}" transform="translate(6.5 6) scale(.87)"/>
                    @break
                @case('permata')
                    <rect x="17" y="17" width="66" height="66" rx="6" transform="rotate(45 50 50)"/><rect class="kad-tepi" x="21.5" y="21.5" width="57" height="57" rx="3" transform="rotate(45 50 50)"/>
                    @break
                @case('plak')
                    <path d="M10 26h80a9 9 0 0 0 8 8v32a9 9 0 0 0-8 8H10a9 9 0 0 0-8-8V34a9 9 0 0 0 8-8z"/><path class="kad-tepi" d="M14 30h72a10 10 0 0 0 8 8v24a10 10 0 0 0-8 8H14a10 10 0 0 0-8-8V38a10 10 0 0 0 8-8z"/>
                    @break
                @default
                    <circle cx="50" cy="50" r="49"/>
            @endswitch
        </svg>
        @if ($seal === 'gambar')
            @if ($photo)<img src="{{ $photo }}" alt="">@else<x-customer.icon name="cam" />@endif
        @elseif ($mark)<svg viewBox="0 0 24 24" class="kad-ikon"><path d="{{ App\Support\CardLook::MARKS[$mark] }}"/></svg>
        @else<span style="--muat:{{ $fit(in_array($seal, ['permata', 'lilin'], true) ? 46 : 58) }}" @if ($live) x-text="{{ $live }}" @endif>{{ $initials }}</span>@endif
    </i>
@endif
