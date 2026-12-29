@props(['name', 'label', 'options'])
{{-- Beberapa pilihan dalam satu baris. Kunci kosong bermaksud ikut rekaan asal. --}}
<div class="d-pilih" role="group" aria-label="{{ $label }}">@foreach ($options as $value => $text)<button type="button" x-on:click="set('{{ $name }}', @js($value === '' ? null : $value))" x-bind:aria-pressed="look.{{ $name }} === @js($value === '' ? null : $value) ? 'true' : 'false'">{{ $text }}</button>@endforeach</div>
