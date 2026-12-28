@use('App\Support\AlbumLife')
@props(['event'])
{{-- Bila album tamat dan bila gambarnya dipadam. Tarikh pemadaman hanya ditunjukkan selepas ia diberitahu melalui e-mel. --}}
@if (AlbumLife::near($event) && $event->media()->exists())
    @php
        $date = fn ($at) => $at->locale(app()->getLocale())->isoFormat('LL');
        $end = $event->albumUntil();
        $kept = AlbumLife::keptUntil($event);
    @endphp
    <div class="d-ban">
        <span><b>{{ __($end->endOfDay()->isPast() ? 'album.ended' : 'album.ends', ['date' => $date($end)]) }}</b><br>{{ $kept ? __('album.kept', ['date' => $date($kept)]) : __('album.kept.soon') }} <a class="d-lk" href="{{ lroute('tiket') }}">{{ __('album.more') }}</a></span>
        {{ $slot }}
    </div>
@endif
