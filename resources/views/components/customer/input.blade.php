@props(['name', 'label', 'value' => '', 'type' => 'text', 'hint' => null, 'wide' => false])
{{-- Ralat datang daripada pelayan selepas halaman dimuat, atau daripada simpanan automatik editor kad. --}}
<label @class(['d-f', 'd-w' => $wide])>{{ $label }}
    <input type="{{ $type }}" name="{{ $name }}" @if ($type !== 'password') value="{{ old($name, $value) }}" @endif autocomplete="off" @error($name) aria-invalid="true" @enderror {{ $attributes }}>
    <span class="d-err" data-ralat="{{ $name }}">{{ $errors->first($name) }}</span>
    @if ($hint)<small>{{ $hint }}</small>@endif
</label>
