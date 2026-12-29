@props(['name', 'label', 'example' => null, 'rows' => null])
@php($most = App\Support\CardLook::LONG[$name])
<label class="d-f d-w">{{ $label }}
    @if ($rows)<textarea rows="{{ $rows }}" maxlength="{{ $most }}" placeholder="{{ $example }}" x-model="look.{{ $name }}"></textarea>
    @else<input type="text" maxlength="{{ $most }}" autocomplete="off" placeholder="{{ $example }}" x-model="look.{{ $name }}">@endif
    <span class="d-err" data-ralat="look.{{ $name }}"></span>
</label>
