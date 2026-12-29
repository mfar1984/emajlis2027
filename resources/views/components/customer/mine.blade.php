@props(['draft'])
@if ($draft['card'] === null)
<div class="relative isolate flex min-h-56 flex-col justify-end overflow-hidden bg-cocoa p-6 text-white">
    <img src="{{ asset('images/kecil-lampu.webp') }}" alt="" class="absolute inset-0 -z-10 size-full object-cover opacity-45">
    <p class="t-small font-semibold">{{ App\Support\EventForm::typeName($draft['type'], $draft['type_name'] ?? null) }}</p>
    <h2 class="t-3 [overflow-wrap:anywhere]">{{ $draft['name'] }}</h2>
    <p>{{ Carbon\CarbonImmutable::parse($draft['date'])->locale(app()->getLocale())->isoFormat('dddd, LL') }}</p>
</div>
@else
@inject('catalog', 'App\Support\CardCatalog')
{{-- Kad pelanggan sendiri di atas warna kadnya. --}}
@php
    $card = $catalog->find($draft['card']);
    // Tarikh dan tempat contoh tidak boleh kelihatan seperti maklumat pelanggan.
    $blank = [...$draft['date'] ? [] : ['date' => __('jemput.date.later')], ...$draft['venue'] ? [] : ['venue' => null]];
@endphp
<div class="kad-panel" data-design="{{ $card['slug'] }}">
    <style>{!! $catalog->css([$card]) !!}</style>
    <div class="kad-motif" aria-hidden="true"></div>
    <x-marketing.kad-thumb :card="$card" :samples="collect([[...$catalog->personal($card, $draft), ...$blank]])" />
</div>
@endif
