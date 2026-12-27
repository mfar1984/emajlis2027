<x-customer.dash :title="__('urus.tab.urus.album')" :event="$event" at="urus.album">
    <div class="d-in">
        <div class="d-hd"><h1 class="d-h1">{{ __('urus.tab.urus.album') }}</h1></div>
        @if ($event->plan)
            <div class="d-cam">
                <div class="d-lens" aria-hidden="true"><img src="{{ asset('images/kecil-lampu.webp') }}" alt=""><i></i></div>
                <div>
                    <h2>{{ __('urus.album.wait') }}</h2>
                    <p>{{ __('urus.album.about') }}</p>
                    <p>{{ ($until = $event->albumUntil()) ? __('urus.album.until', ['date' => $until->locale(app()->getLocale())->isoFormat('LL')]) : __('urus.album.days', ['n' => $event->album_days]) }}</p>
                </div>
            </div>
        @else
            <x-customer.locked :$event :title="__('urus.album.locked')" :about="__('urus.album.locked.about')" />
        @endif
    </div>
</x-customer.dash>
