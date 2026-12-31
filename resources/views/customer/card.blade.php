@inject('catalog', 'App\Support\CardCatalog')
@php
    $name = $catalog->name($card);
    $samples = collect($catalog->occasions())->map(fn ($event, $occasion) => $catalog->sample($event, $card, $occasion));
    $start = array_key_first($catalog->occasions($card));
    $samples = $samples->only($start)->union($samples)->put('lain', $catalog->sample($catalog->types()['lain'], $card, 'lain'));
    $own = collect(['type', 'type_name', 'name', 'date', 'time', 'venue'])->mapWithKeys(fn ($field) => [$field => (string) old($field, $draft[$field] ?? '')])->all();
    $own['type'] = isset($samples[$own['type']]) ? $own['type'] : '';
@endphp
<x-layouts.marketing :title="__('tempah.title')" :index="false">
    <x-slot:head><style>{!! $catalog->css([$card]) !!}</style></x-slot:head>
    <section class="wrap pt-4 pb-24">
        <nav class="crumbs" aria-label="{{ __('shop.crumbs') }}"><a href="{{ lroute('kad-digital') }}">{{ __('nav.card') }}</a><span aria-hidden="true">/</span><a href="{{ lroute('kad-digital.kad', ['card' => $card['slug']]) }}">{{ $name }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ __('tempah.title') }}</span></nav>
        <x-customer.steps :at="1" />
        {{-- Kad mempunyai borang ucapannya sendiri, jadi borang ini tidak boleh membungkusnya. --}}
        <div class="try-grid" x-data="order(@js($samples), '{{ $start }}', @js($own), @js($catalog->looks([$card])))">
            <form id="isi-kad" method="post" action="{{ lroute('kad-digital.tempah', ['card' => $card['slug']]) }}" class="order-box">
                @csrf
                <h1 class="t-2">{{ __('tempah.title') }}</h1>
                <p class="mt-2 text-muted">{{ __('tempah.about') }}</p>
                @if ($errors->isNotEmpty())<p class="mt-4 font-semibold text-terra-deep" role="alert">{{ $errors->first('session') ?: __('ticket.check') }}</p>@endif
                <div class="mt-7 grid gap-5">
                    <label class="field">{{ __('menu.events') }}
                        <span class="shop-pick"><select name="type" x-model="at">@foreach (config('site.occasions') as $group => $of)<optgroup label="{{ __("occasions.$group") }}">@foreach (array_keys($of['items']) as $occasion)<option value="{{ $occasion }}" @selected($occasion === ($own['type'] ?: $start))>{{ __("occasions.$occasion") }}</option>@endforeach</optgroup>@endforeach<option value="lain" @selected($own['type'] === 'lain')>{{ __('occasions.lain') }}</option></select><svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5L6 8l3.5-3.5"/></svg></span>
                    </label>
                    <div x-show="at === 'lain'" @if ($own['type'] !== 'lain') x-cloak @endif><x-customer.field name="type_name" :label="__('gambar.type.own')" :value="$own['type_name']" x-model="kind" x-bind:required="at === 'lain'" maxlength="40" autocomplete="off" :placeholder="__('gambar.type.eg')" /></div>
                    <x-customer.field name="name" :label="__('order.names')" :value="$own['name']" x-model="names" required maxlength="60" autocomplete="off" placeholder="{{ $samples->first()['name'] }}" x-bind:placeholder="cards[at].name" />
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-customer.field name="date" type="date" :label="__('order.date')" :value="$own['date']" :hint="__('tempah.date.hint')" x-model="day" min="{{ now(config('admin.timezone'))->toDateString() }}" />
                        <x-customer.field name="time" type="time" :label="__('tempah.time')" :value="$own['time']" x-model="time" />
                    </div>
                    <x-customer.field name="venue" :label="__('tempah.venue')" :value="$own['venue']" x-model="venue" maxlength="200" autocomplete="off" placeholder="Dewan Seri Melati" />
                </div>
            </form>
            <aside class="kad try-view" data-design="{{ $card['slug'] }}" aria-label="{{ __('tempah.your.card') }}">
                <div class="kad-motif" aria-hidden="true"></div>
                <x-marketing.kad-phone :samples="$samples" :card="$card" :qr="$qr" />
                <p class="try-note">{{ __('tempah.sample') }}</p>
            </aside>
            <div class="try-go">
                <button form="isi-kad" class="btn btn-primary w-full">{{ __('tempah.next') }}</button>
                <p class="mt-3 text-center t-small text-muted">{{ __('tempah.free') }} <a href="{{ lroute('kad-digital') }}" class="link-terra">{{ __('order.change') }}</a></p>
            </div>
        </div>
    </section>
</x-layouts.marketing>
