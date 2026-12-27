@props(['name', 'label', 'value' => '', 'type' => 'text', 'hint' => null])
@php($wrong = $errors->has($name))
<label class="field content-start">{{ $label }}
    <input type="{{ $type }}" name="{{ $name }}" @if ($type !== 'password') value="{{ old($name, $value) }}" @endif @if ($wrong) aria-invalid="true" @endif @if ($wrong || $hint) aria-describedby="nota-{{ $name }}" @endif {{ $attributes }}>
    @if ($wrong)
        <span id="nota-{{ $name }}" class="font-medium text-terra-deep">{{ $errors->first($name) }}</span>
    @elseif ($hint)
        <span id="nota-{{ $name }}" class="t-small font-normal text-muted">{{ $hint }}</span>
    @endif
</label>
