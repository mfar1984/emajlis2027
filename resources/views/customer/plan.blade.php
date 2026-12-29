@inject('catalog', 'App\Support\CardCatalog')
@php
    $plans = collect(config('site.camera_plans'))->mapWithKeys(fn ($plan) => [$plan => config("site.plans.$plan.price")]);
@endphp
<x-layouts.marketing :title="__('order.title')" :index="false">
    <section class="wrap pt-6 pb-24">
        <x-customer.steps :at="3" />
        <form method="post" action="{{ lroute('tempah.pakej') }}" class="order-grid" x-data="offer({{ $card['price'] }}, @js($covered ? [...$plans, 'baki' => 0] : $plans), @js(['url' => lroute('tempah.kod'), 'code' => old('code', ''), 'note' => $errors->first('code'), 'retry' => __('promo.retry')]))">
            @csrf
            <input type="hidden" name="stamp" value="{{ App\Http\Controllers\Customer\Draft::stamp($draft) }}">
            <fieldset class="order-box">
                <legend class="float-left mb-6 w-full"><h1 class="t-2">{{ __('order.package', ['camera' => __('camera.name')]) }}</h1><span class="mt-2 block text-muted">{{ __('tempah.camera.about') }}</span></legend>
                <div class="clear-both grid gap-3">
                    @if ($errors->has('plan'))<p class="font-semibold text-terra-deep" role="alert">{{ $errors->first('plan') }}</p>@endif
                    @if ($covered)<label class="option"><input type="radio" name="plan" value="baki" x-model="plan"><span><b>{{ __('tempah.cover') }}</b><span class="text-muted">{{ __('tempah.cover.about') }}</span></span><span>RM0</span></label>@endif
                    <label class="option"><input type="radio" name="plan" value="" x-model="plan" checked><span><b>{{ __('order.card.only') }}</b><span class="text-muted">{{ __('order.card.only.body') }}</span></span><span>RM{{ $card['price'] }}</span></label>
                    @foreach ($plans as $plan => $price)
                        <label class="option"><input type="radio" name="plan" value="{{ $plan }}" x-model="plan"><span><b>{{ __('camera.name') }}, {{ __("pricing.$plan.name") }}</b><span class="text-muted">{{ __("pricing.$plan.1") }}. {{ __("pricing.$plan.4", plan_terms($plan)) }}.</span><br><span class="gift">{{ __('offer.free', ['price' => $card['price']]) }}</span></span><span>RM{{ $price }}</span></label>
                    @endforeach
                    <p class="mt-1 text-muted">{{ __('order.corporate', ['price' => config('site.plans.corporate.price')]) }} <a href="{{ lroute('korporat') }}" class="link-terra">{{ __('pricing.corporate.cta') }}</a></p>
                </div>
            </fieldset>
            <aside class="order-view" aria-label="{{ __('order.summary') }}">
                <x-customer.mine :draft="$draft" />
                <div class="p-6">
                    <div class="mb-5 flex flex-wrap items-baseline justify-between gap-x-4"><h2 class="t-3">{{ $draft['name'] }}</h2><a href="{{ lroute('kad-digital.tempah', ['card' => $card['slug']]) }}" class="link-terra">{{ __('tempah.edit') }}</a></div>
                    <x-marketing.sum :price="$card['price']" promo />
                    <div class="mt-5">
                        <label for="kod" class="font-semibold">{{ __('promo.have') }}</label>
                        <div class="code">
                            <input id="kod" name="code" value="{{ old('code') }}" x-model="code" @input="forget()" @keydown.enter.prevent="check()" maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="nota-kod" :aria-invalid="wrong">
                            <button type="button" class="btn btn-secondary" @click="check()" :disabled="busy || ! code.trim()">{{ __('promo.apply') }}</button>
                        </div>
                        <p id="nota-kod" class="mt-2 font-medium" :class="wrong ? 'text-terra-deep' : 'text-sage'" role="status" x-show="note" x-text="note">{{ $errors->first('code') }}</p>
                    </div>
                    <p class="mt-5 t-small text-muted">{{ __('tempah.fixed') }}</p>
                    <button class="btn btn-primary mt-3 w-full">{{ __('order.pay') }}</button>
                    <p class="mt-3 t-small text-muted">{{ __('receipt.methods', ['methods' => implode(', ', config('site.payments'))]) }}</p>
                    <x-marketing.agree text="order" class="mt-2" />
                </div>
            </aside>
        </form>
    </section>
</x-layouts.marketing>
