@props(['name'])
@php($paths = [
    'flip' => 'M4 9a8 8 0 0 1 14-3l2 2M20 4v4h-4M20 15a8 8 0 0 1-14 3l-2-2M4 20v-4h4',
    'mic' => 'M12 3a3 3 0 0 1 3 3v5a3 3 0 0 1-6 0V6a3 3 0 0 1 3-3zM5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21',
    'stop' => 'M7 7h10v10H7z',
    'album' => 'M4 4h16v16H4zM4 16l5-5 5 5 2.5-2.5L20 17M15.5 8.5h.01',
    'x' => 'M6 6l12 12M18 6L6 18',
    'back' => 'M14.5 5l-7 7 7 7',
    'go' => 'M9.5 5l7 7-7 7',
    'down' => 'M12 4v11M7.5 11l4.5 4.5 4.5-4.5M5 20h14',
])
<svg {{ $attributes->merge(['class' => 'km-ic']) }} viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $paths[$name] }}"/></svg>
