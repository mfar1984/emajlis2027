@props(['name', 'on', 'title', 'about' => null])
<label class="d-sw"><span><b>{{ $title }}</b>@if ($about)<small>{{ $about }}</small>@endif</span><input type="hidden" name="{{ $name }}" value="0"><input type="checkbox" role="switch" name="{{ $name }}" value="1" @checked($on) {{ $attributes }}></label>
