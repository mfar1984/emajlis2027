@use('App\Notifications\Receipt')
<x-customer.dash :title="__('menu.wall')" :event="$event" at="urus.skrin">
    <div class="d-in">
        <div class="d-hd"><h1 class="d-h1">{{ __('menu.wall') }}</h1></div>
        <div class="d-sell">
            {{-- Skrin sebenar dengan gambar contoh, dalam warna kad pelanggan. --}}
            <iframe src="{{ lroute('urus.skrin.cuba', ['event' => $event]) }}" title="{{ __('skrin.try') }}" tabindex="-1" loading="lazy"></iframe>
            <div>
                <h2>{{ __('features.wall.title') }}</h2>
                <p>{{ __('skrin.sell') }}</p>
                <ul>@foreach (['live', 'approve', 'wishes', 'design'] as $point)<li><x-customer.icon name="tick" />{{ __("skrin.sell.$point") }}</li>@endforeach</ul>
                @error('screen')<p class="d-err" role="alert">{{ $message }}</p>@enderror
                <div class="d-row">
                    @if ($event->viewer)
                        <p>{{ __('bantu.buy', ['owner' => $event->customer->name]) }}</p>
                    @elseif (! $event->active)
                        <p>{{ __('urus.unpaid') }}</p>
                    @elseif (! $event->plan)
                        <p>{{ __('skrin.sell.camera') }}</p>
                        <a class="d-btn d-pri" href="{{ lroute('urus.kamera', ['event' => $event]) }}">{{ __('urus.camera.add') }}</a>
                    @elseif ($event->screenOver())
                        <p>{{ __('skrin.over') }}</p>
                    @elseif ($price !== null)
                        <form method="post" action="{{ lroute('urus.skrin.beli', ['event' => $event]) }}">@csrf<x-customer.code /><button class="d-btn d-pri">{{ __('skrin.buy', ['price' => Receipt::money($price * 100)]) }}</button></form>
                    @else
                        <p>{{ __('skrin.ask') }}</p>
                        <a class="d-btn d-pri" href="{{ lroute('tiket') }}">{{ __('urus.help') }}</a>
                    @endif
                    <a class="d-btn d-dim" href="{{ lroute('urus.skrin.cuba', ['event' => $event]) }}" target="_blank" rel="noopener">{{ __('skrin.try') }}</a>
                </div>
            </div>
        </div>
    </div>
</x-customer.dash>
