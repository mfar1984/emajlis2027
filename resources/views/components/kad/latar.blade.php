@props(['design', 'drawn'])
{{-- Latar pilihan tuan rumah dan hiasan rekaan di atasnya. Warna dan kedudukannya datang daripada --l-* pada badan halaman. --}}
@php($motion = $design['motion'] ?? null)
@if ($drawn['back'])<div class="kad-latar" data-edit="back" aria-hidden="true">@if ($drawn['photo'])<img src="{{ $drawn['photo'] }}" alt="">@endif</div>@endif
@if (! $drawn['back'] || $drawn['look']['art'])
    @if ($motion)
        <x-marketing.kad-gerak :motion="[...$motion, 'latar' => $drawn['back'] ? null : $motion['latar'], 'jatuh' => $drawn['look']['fall'] ? $motion['jatuh'] ?? null : null]" />
    @elseif ($design['art'] && ! $drawn['back'])
        <img class="kad-lukisan-diam" src="{{ $design['art'] }}" alt="">
    @endif
@elseif ($motion && $drawn['look']['fall'] && isset($motion['jatuh']))
    <x-marketing.kad-gerak :motion="[...$motion, 'latar' => null, 'kumpulan' => []]" />
@endif
