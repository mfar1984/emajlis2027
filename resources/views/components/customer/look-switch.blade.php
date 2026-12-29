@props(['name', 'title', 'about' => null])
{{-- Suis untuk satu pilihan rupa. Ia tiada nama, kerana rupa dihantar sekali gus sebagai "look". --}}
<label {{ $attributes->merge(['class' => 'd-sw']) }}><span><b>{{ $title }}</b>@if ($about)<small>{{ $about }}</small>@endif</span><input type="checkbox" role="switch" x-bind:checked="look.{{ $name }}" x-on:change="set('{{ $name }}', $el.checked)"></label>
