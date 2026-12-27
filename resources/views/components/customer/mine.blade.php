@props(['draft'])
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
