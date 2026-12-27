<x-customer.dash :title="__('urus.seats')" :event="$event" at="urus.tetamu">
    <div class="d-in">
        <div class="d-hd"><h1 class="d-h1">{{ __('urus.tab.urus.tetamu') }}</h1></div>
        <x-customer.guest-tabs :$event at="seats" />
        <x-customer.locked :$event :title="__('urus.seats.locked')" :about="__('urus.seats.locked.about')" />
    </div>
</x-customer.dash>
