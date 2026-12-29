@php
    $own = collect(['type', 'type_name', 'name', 'date'])->mapWithKeys(fn ($field) => [$field => (string) old($field, ($field === 'type' ? $type : null) ?? $draft[$field] ?? '')])->all();
    $own['type'] = in_array($own['type'], $types, true) ? $own['type'] : $types[0];
    $today = now(config('admin.timezone'))->toImmutable();
@endphp
<x-layouts.marketing :title="__('gambar.title')" :description="__('gambar.about')">
    <section class="wrap pt-6 pb-24">
        <div class="mx-auto max-w-[60rem]"><x-customer.steps :at="1" :first="__('gambar.step')" /></div>
        <div class="account-grid">
            <form method="post" action="{{ lroute('tempah.kamera') }}" class="order-box" x-data="{ type: @js($own['type']) }">
                @csrf
                <h1 class="t-2">{{ __('gambar.title') }}</h1>
                <p class="mt-2 text-muted">{{ __('gambar.about') }}</p>
                @if ($errors->isNotEmpty())<p class="mt-4 font-semibold text-terra-deep" role="alert">{{ $errors->first('session') ?: __('ticket.check') }}</p>@endif
                <div class="mt-7 grid gap-5">
                    <label class="field">{{ __('gambar.type') }}
                        <span class="shop-pick"><select name="type" x-model="type">@foreach ($types as $type)<option value="{{ $type }}" @selected($type === $own['type'])>{{ __("occasions.$type") }}</option>@endforeach</select><svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5L6 8l3.5-3.5"/></svg></span>
                    </label>
                    <div x-show="type === 'lain'" @if ($own['type'] !== 'lain') x-cloak @endif><x-customer.field name="type_name" :label="__('gambar.type.own')" :value="$own['type_name']" x-bind:required="type === 'lain'" maxlength="40" autocomplete="off" :placeholder="__('gambar.type.eg')" /></div>
                    <x-customer.field name="name" :label="__('gambar.name')" :value="$own['name']" required maxlength="60" autocomplete="off" placeholder="Countdown {{ $today->addMonths(2)->year }}" />
                    <div>
                        <x-customer.field name="date" type="date" :label="__('gambar.date')" :value="$own['date']" required min="{{ $today->toDateString() }}" />
                        <p class="mt-2 t-small text-muted">{{ __('gambar.date.hint') }} {{ __('waktu.change') }} <span x-show="type === 'countdown'">{{ __('gambar.date.eve') }}</span></p>
                    </div>
                </div>
                <button class="btn btn-primary mt-7 w-full">{{ __('tempah.next') }}</button>
                <p class="mt-3 text-center t-small text-muted">{{ __('tempah.free') }} <a href="{{ lroute('kad-digital') }}" class="link-terra">{{ __('gambar.want.card') }}</a></p>
            </form>
            <aside class="order-view">
                <img src="{{ asset('images/kecil-lampu.webp') }}" alt="" class="h-52 w-full object-cover">
                <div class="p-6">
                    <h2 class="t-3">{{ __('gambar.how') }}</h2>
                    <ol class="mt-4 grid gap-3">@foreach ([1, 2, 3] as $n)<li class="flex gap-3"><x-marketing.tick class="mt-1" /><span>{{ __("gambar.how.$n") }}</span></li>@endforeach</ol>
                    <p class="mt-6 text-muted"><b class="t-3 text-ink">RM{{ config('site.plans.camera.price') }}</b> {{ __('pricing.once') }}</p>
                </div>
            </aside>
        </div>
    </section>
</x-layouts.marketing>
