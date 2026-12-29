@props(['name', 'title', 'about', 'many' => false, 'live' => null])
{{-- Pemuat naik gambar. Gambar dikecilkan dalam pelayar dan dihantar terus, satu demi satu. --}}
<label class="d-naik"><input type="file" accept="image/jpeg,image/png,image/webp" @if ($many) multiple @endif x-on:change.stop="upload('{{ $name }}', $el)" x-on:input.stop><x-customer.icon name="back-photo" /><span><b>{{ $title }}</b><small x-text="sending === '{{ $name }}' ? @js(__('studio.photo.busy')) : {{ $live ?? Js::from($about) }}">{{ $about }}</small></span></label>
<span class="d-err" data-ralat="{{ $name }}"></span>
