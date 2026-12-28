@use('App\Notifications\Receipt')
<x-customer.dash :title="__('urus.camera.add')" :event="$event" at="urus.bayaran">
    <div class="d-in">
        <div class="d-hd"><div><h1 class="d-h1">{{ __('urus.camera.add') }}</h1><p>{{ $credit ? __('urus.camera.credit', ['price' => Receipt::money($credit)]) : __('tempah.camera.about') }}</p></div></div>
        <form method="post" action="{{ lroute('urus.kamera', ['event' => $event]) }}" class="d-box d-narrow">
            @csrf
            @error('plan')<p class="d-err" role="alert">{{ $message }}</p>@enderror
            @foreach ($prices as $plan => $price)
                <label class="d-opt"><input type="radio" name="plan" value="{{ $plan }}" @checked($loop->first)><span><b>{{ __('camera.name') }}, {{ __("pricing.$plan.name") }}</b><small>{{ __("pricing.$plan.1") }}. {{ __("pricing.$plan.4", plan_terms($plan)) }}. {{ __('tempah.seating') }}</small></span><span><b>{{ Receipt::money($price) }}</b>@if ($credit)<small><s>RM{{ config("site.plans.$plan.price") }}</s></small>@endif</span></label>
            @endforeach
            <x-customer.code />
            <button class="d-btn d-pri d-wide d-mt">{{ __('order.pay') }}</button>
            <p class="d-mu d-sm d-mt">{{ __('receipt.methods', ['methods' => implode(', ', config('site.payments'))]) }}</p>
        </form>
    </div>
</x-customer.dash>
