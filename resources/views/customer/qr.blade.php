@php($locale = $event->locale)
<x-customer.dash :title="__('menu.table')" :event="$event" at="urus.kad-qr">
    <div class="d-in">
        <div class="d-hd d-noprint">
            <div><h1 class="d-h1">{{ __($event->camera_only ? 'gambar.print' : 'menu.table') }}</h1><p>{{ $tables->isEmpty() ? __($event->camera_only ? 'gambar.print.about' : 'qr.generic') : __('qr.about', ['n' => $tables->count(), 'pages' => ceil($tables->count() / 4)]) }}</p></div>
            <button type="button" class="d-btn d-pri" onclick="print()"><x-customer.icon name="print" />{{ __('qr.print') }}</button>
        </div>
        @if ($tables->isEmpty())
            <div class="d-row d-noprint d-qrset">
                <form method="get" class="d-row"><label class="d-f">{{ __('qr.copies') }}<select name="copies" onchange="this.form.submit()">@foreach ([4, 8, 20, 40, 80, 120, 200] as $n)<option @selected(count($cards) === $n)>{{ $n }}</option>@endforeach</select></label></form>
                @unless ($event->camera_only)<a class="d-lk" href="{{ lroute('urus.meja', ['event' => $event]) }}">{{ __('qr.seats') }}</a>@endunless
            </div>
        @endif
        <svg width="0" height="0" aria-hidden="true" style="position: absolute">@foreach ($codes as $at => $code)<symbol id="qr{{ $at }}" viewBox="-1 -1 {{ $code['size'] + 2 }} {{ $code['size'] + 2 }}"><path d="{{ $code['path'] }}" fill="#000"/></symbol>@endforeach</svg>
        <div class="d-sheets">
            @foreach (array_chunk($cards, 4) as $sheet)
                <div class="d-a4">
                    @foreach ($sheet as $card)
                        <article>
                            <p>{{ __('qr.card.lead', [], $locale) }}</p>
                            <h2 @class(['d-long' => mb_strlen($event->name) > 18])>{{ $event->name }}</h2>
                            <svg role="img" aria-label="QR {{ $card['label'] }}"><use href="#qr{{ $card['qr'] }}"/></svg>
                            <p>{{ __($event->camera_only ? 'gambar.card.how' : 'qr.card.how', [], $locale) }}</p>
                            @if ($card['label'])<b>{{ $card['label'] }}@if ($card['tag'])<small>{{ $card['tag'] }}</small>@endif</b>@endif
                        </article>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</x-customer.dash>
