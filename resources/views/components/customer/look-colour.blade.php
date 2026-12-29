@props(['name', 'label', 'now' => null])
{{-- Pemilih warna. Warna semasa ditunjukkan walaupun ia masih mengikut rekaan. --}}
<label class="d-warna"><input type="color" x-bind:value="look.{{ $name }} ?? {{ $now ?? "colours.$name" }}" x-on:input="tint('{{ $name }}', $el.value)" x-on:change="set('{{ $name }}', $el.value)"><span>{{ $label }}</span></label>
