@props(['id', 'icon', 'summary'])
<details class="d-ac" name="bahagian" id="{{ $id }}">
    <summary><x-customer.icon :name="$icon" /><span><b>{{ __("urus.part.$id") }}</b><small data-ringkas="{{ $id }}">{{ $summary[$id] }}</small></span><x-customer.icon name="go" /></summary>
    <div>{{ $slot }}</div>
</details>
