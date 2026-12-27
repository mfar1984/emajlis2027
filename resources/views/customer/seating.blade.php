<x-customer.dash :title="__('urus.seats')" :event="$event" at="urus.tetamu" seating>
    <div class="d-in">
        @unless ($print ?? false)
            <div class="d-hd"><h1 class="d-h1">{{ __('urus.tab.urus.tetamu') }}</h1></div>
            <x-customer.guest-tabs :$event at="seats" />
        @endunless
        <x-inertia::app />
    </div>
</x-customer.dash>
