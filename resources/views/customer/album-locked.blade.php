<x-customer.dash :title="__('urus.tab.urus.album')" :event="$event" at="urus.album">
    <div class="d-in">
        <div class="d-hd"><h1 class="d-h1">{{ __('urus.tab.urus.album') }}</h1></div>
        <x-customer.locked :$event :title="__('urus.album.locked')" :about="__('urus.album.locked.about')" />
    </div>
</x-customer.dash>
