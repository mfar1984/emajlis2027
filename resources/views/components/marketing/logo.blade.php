@props(['dark' => false])
@if ($logo = site_image('logo'))
<span {{ $attributes->merge(['class' => 'inline-flex'.($dark ? ' rounded-lg bg-white px-3 py-2' : '')]) }}><img src="{{ $logo }}" alt="{{ config('site.name') }}" class="h-9 w-auto max-w-52 object-contain"></span>
@else
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5 text-xl font-bold tracking-tight']) }}>
    <svg width="28" height="28" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M3 9V6a3 3 0 0 1 3-3h3M19 3h3a3 3 0 0 1 3 3v3M25 19v3a3 3 0 0 1-3 3h-3M9 25H6a3 3 0 0 1-3-3v-3"/><circle cx="14" cy="14" r="4.6" fill="var(--color-terra)" stroke="none"/></svg>
    {{ config('site.name') }}
</span>
@endif
