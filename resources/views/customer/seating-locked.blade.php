<x-customer.dash :title="__('urus.seats')" :event="$event" at="urus.meja">
    <div class="d-in">
        <div class="d-hd"><h1 class="d-h1"><span class="d-tel">{{ __('urus.tab.urus.tetamu') }}</span><span class="d-pc">{{ __('urus.seats') }}</span></h1></div>
        <x-customer.guest-tabs :$event at="seats" />
        <x-customer.locked :$event :title="__('urus.seats.locked')" :about="__('urus.seats.locked.about')" />
    </div>
</x-customer.dash>
