<x-customer.dash :title="__('urus.seats')" :event="$event" at="urus.meja" seating>
    <div class="d-in">
        @unless ($print ?? false)
            <div class="d-hd"><h1 class="d-h1"><span class="d-tel">{{ __('urus.tab.urus.tetamu') }}</span><span class="d-pc">{{ __('urus.seats') }}</span></h1></div>
            <x-customer.guest-tabs :$event at="seats" />
        @endunless
        <x-inertia::app />
    </div>
</x-customer.dash>
