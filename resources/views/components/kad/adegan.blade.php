@props(['card'])
@inject('catalog', 'App\Support\CardCatalog')
{{-- Adegan 3D di belakang seluruh kad. Lapisannya daripada koleksi-kad/{slug}/adegan, dan gerakannya daripada resources/js/adegan. --}}
@php($scene = $catalog->scene($card))
<div {{ $attributes->merge(['class' => 'adegan']) }} x-data="adegan" data-adegan="{{ $card['slug'] }}" data-folder="{{ $scene['folder'] }}" data-versi="{{ $scene['version'] }}" aria-hidden="true">
    <style>{!! $scene['css'] !!}</style>
    <div class="adegan-pentas">{!! $scene['html'] !!}</div>
</div>
