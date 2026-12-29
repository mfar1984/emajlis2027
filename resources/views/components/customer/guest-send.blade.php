@props(['row' => 'row'])
{{-- Membuka WhatsApp dalam tab baharu untuk satu keluarga. Baris itu ditanda selepas borang dihantar. --}}
<form method="post" x-bind:action="{{ $row }}.send" target="_blank" x-on:submit="sent({{ $row }})" x-show="['wait', 'unsent'].includes({{ $row }}.state)" {{ $attributes }}>
    @csrf
    <button class="d-btn" x-bind:class="{{ $row }}.state === 'unsent' && 'd-pri'" x-bind:aria-label="`${ {{ $row }}.state === 'unsent' ? text.send : text.remind } ${ {{ $row }}.name }`"><x-customer.icon name="share" /><span x-text="{{ $row }}.state === 'unsent' ? text.send : text.remind"></span></button>
</form>
