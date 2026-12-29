@props(['title', 'event' => null, 'at' => null, 'head' => null, 'seating' => false])
{{-- Rangka dashboard pelanggan. Halaman susun meja memuatkan pelan React, jadi ia tidak memakai app.css. --}}
@php
    // Halaman yang tidak boleh dibuka oleh pembantu tidak disenaraikan, termasuk yang hanya menawarkan pembelian.
    $pages = ['urus.kad' => 'card', 'urus.tetamu' => 'guests', 'urus.meja' => 'tables', 'urus.album' => 'album', 'urus.skrin' => 'screen', 'urus.video' => 'video', 'urus.kad-qr' => 'qr-cards', 'urus.bayaran' => 'payments', 'urus.bersama' => 'helpers'];
    $locked = fn (string $name) => $event && (! $event->plan && $name === 'urus.album' || ! $event->hall_display && $name === 'urus.skrin' || ! $event->recap_on && $name === 'urus.video');
    // Acara kamera sahaja tiada kad, tetamu atau meja.
    $none = $event?->camera_only ? ['urus.kad', 'urus.tetamu', 'urus.meja'] : [];
    $open = fn (string $name) => ! in_array($name, $none, true) && (! $event || ! isset($pages[$name]) || $event->may($pages[$name]) && ! ($event->viewer && $locked($name)));
    $tabs = $event ? array_filter(['urus' => 'home', 'urus.kad' => 'card', 'urus.tetamu' => 'users', 'urus.album' => 'cam', 'urus.lagi' => 'more'], $open, ARRAY_FILTER_USE_KEY) : [];
    $me = auth('customer')->user();
    // Menu sisi pada komputer menunjukkan setiap halaman. Telefon memakai lima tab di bawah.
    $side = [
        ...$event ? [
            ['', [['urus', 'home', __('urus.tab.urus')], ['urus.kad', 'card', __('urus.tab.urus.kad')]]],
            [__('urus.tab.urus.tetamu'), [['urus.tetamu', 'users', __('urus.guest.list')], ['urus.meja', 'plan', __('urus.seats')]]],
            [__('urus.side.day'), [['urus.album', 'cam', __('urus.tab.urus.album')], ['urus.skrin', 'screen', __('menu.wall')], ...App\Support\Recap::offered($event) ? [['urus.video', 'play', __('video.title')]] : [], ...$event->plan ? [['urus.kad-qr', 'print', __($event->camera_only ? 'gambar.print' : 'menu.table')]] : []]],
        ] : [],
        [__('urus.account'), [...$event ? [['urus.bersama', 'team', __('bantu.title')], ['urus.bayaran', 'pay', __('urus.payments')]] : [], ['majlis', 'cal', __('majlis.title')], ['tiket', 'help', __('urus.help')], ['akaun', 'user', __('urus.account')]]],
    ];
    $side = array_filter(array_map(fn (array $group) => [$group[0], array_filter($group[1], fn (array $link) => $open($link[0]))], $side), fn (array $group) => $group[1]);
    $tab = ['urus.bersama' => 'urus.lagi', 'urus.meja' => 'urus.tetamu', 'urus.bayaran' => 'urus.lagi', 'urus.kad-qr' => 'urus.album', 'urus.skrin' => 'urus.lagi', 'urus.video' => 'urus.album'][$at] ?? $at;
    $days = $event?->daysLeft();
@endphp
<!DOCTYPE html>
<html lang="{{ config('site.locales.'.app()->getLocale().'.html') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title }} | {{ config('site.name') }}</title>
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="{{ site_image('icon') }}">
    {{ $head }}
    <script>document.documentElement.classList.add('js')</script>
    @if ($seating)
        @viteReactRefresh
        @vite(['resources/css/seating.css', 'resources/js/customer/app.tsx'])
    @else
        @vite(['resources/css/app.css', 'resources/css/kamera.css', 'resources/css/dash.css', 'resources/js/app.js'])
    @endif
</head>
<body class="dash">
    <aside class="d-side">
        <a class="d-logo" href="{{ lroute('majlis') }}" aria-label="{{ config('site.name') }}, {{ __('majlis.title') }}"><svg width="24" height="24" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M3 9V6a3 3 0 0 1 3-3h3M19 3h3a3 3 0 0 1 3 3v3M25 19v3a3 3 0 0 1-3 3h-3M9 25H6a3 3 0 0 1-3-3v-3"/><circle cx="14" cy="14" r="4.6" fill="#e58d6b" stroke="none"/></svg><span>{{ config('site.name') }}</span></a>
        <nav aria-label="{{ __('nav.menu') }}">
            @foreach ($side as [$group, $links])
                @if ($group)<h2>{{ $group }}</h2>@endif
                @foreach ($links as [$name, $icon, $label])<a href="{{ lroute($name, $event && str_starts_with($name, 'urus') ? ['event' => $event] : []) }}" title="{{ $label }}" @if ($name === $at) aria-current="page" @endif><x-customer.icon :name="$icon" /><span>{{ $label }}</span>@if ($locked($name))<x-customer.icon name="lock" />@endif</a>@endforeach
            @endforeach
        </nav>
    </aside>
    <div class="d-shell">
    <header class="d-top">
        <div>
            <a class="d-logo" href="{{ lroute('majlis') }}" aria-label="{{ config('site.name') }}, {{ __('majlis.title') }}"><svg width="24" height="24" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M3 9V6a3 3 0 0 1 3-3h3M19 3h3a3 3 0 0 1 3 3v3M25 19v3a3 3 0 0 1-3 3h-3M9 25H6a3 3 0 0 1-3-3v-3"/><circle cx="14" cy="14" r="4.6" fill="var(--d-acc)" stroke="none"/></svg>{{ config('site.name') }}</a>
            <p class="d-path">@if ($event)<b>{{ $event->name }}</b> @if ($days !== null)<span>{{ $event->isOver() ? __('urus.over') : ($days ? trans_choice('urus.days', $days, ['n' => $days]) : __('urus.today')) }}</span>@endif @endif</p>
            <form method="post" action="{{ lroute('bahasa') }}" class="d-lang">@csrf<select name="locale" aria-label="{{ __('nav.language') }}" onchange="this.form.submit()">@foreach (site_locales() as $code => $locale)<option value="{{ $code }}" lang="{{ $locale['html'] }}" @selected($code === app()->getLocale())>{{ $locale['name'] }}</option>@endforeach</select><noscript><button class="d-btn">{{ __('urus.save') }}</button></noscript></form>
            <a class="d-av" href="{{ lroute('akaun') }}" aria-label="{{ __('urus.account') }}, {{ $me->name }}">{{ Str::upper(Str::substr($me->name, 0, 1)) }}</a>
        </div>
    </header>
    <main class="d-main" id="content">{{ $slot }}</main>
    </div>
    @if ($tabs)<nav class="d-btm" style="--n:{{ count($tabs) }}" aria-label="{{ __('nav.menu') }}">@foreach ($tabs as $name => $icon)<a href="{{ lroute($name, ['event' => $event]) }}" @if ($name === $tab) aria-current="page" @endif><x-customer.icon :name="$icon" />{{ __("urus.tab.$name") }}</a>@endforeach</nav>@endif
    @if (session('done'))<p class="d-toast" role="status" x-data="{ on: true }" x-init="setTimeout(() => { on = false }, 3000)" x-show="on" x-transition.opacity>{{ session('done') }}</p>@endif
</body>
</html>
