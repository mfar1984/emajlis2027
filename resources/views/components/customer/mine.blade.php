@props(['draft'])
@inject('catalog', 'App\Support\CardCatalog')
{{-- Kad pelanggan sendiri di atas warna kadnya. --}}
@php($card = $catalog->find($draft['card']))
<div class="kad-panel" data-design="{{ $card['slug'] }}">
    <style>{!! $catalog->css([$card]) !!}</style>
    <div class="kad-motif" aria-hidden="true"></div>
    <x-marketing.kad-thumb :card="$card" :samples="collect([$catalog->personal($card, $draft)])" />
</div>
