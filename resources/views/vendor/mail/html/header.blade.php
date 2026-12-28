@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logo = site_image('logo'))
<img src="{{ $logo }}" height="40" style="height: 40px; width: auto; max-width: 260px;" alt="{{ config('site.name') }}">
@else
{{ config('site.name') }}
@endif
</a>
</td>
</tr>
