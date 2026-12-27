@inject('catalog', 'App\Support\CardCatalog')
<x-layouts.marketing :title="__('majlis.title')" :index="false">
    <x-slot:head><style>{!! $catalog->css($events->map(fn ($event) => $cards->get($event->card))->filter()->unique('slug')) !!}</style></x-slot:head>
    <section class="wrap pt-6 pb-24">
        <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div><p class="text-muted">{{ $customer->name }}</p><h1 class="t-2">{{ __('majlis.title') }}</h1></div>
            <div class="flex flex-wrap items-center gap-3">
                <form method="post" action="{{ lroute('log-keluar') }}">@csrf<button class="btn btn-secondary btn-md">{{ __('akaun.logout') }}</button></form>
                <a href="{{ lroute('kad-digital') }}" class="btn btn-primary btn-md lg:hidden">{{ __('nav.create') }}</a>
            </div>
        </div>
        @if ($draft)
            <p class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-blush p-4"><span><b class="font-semibold">{{ $draft['name'] }}</b> {{ __('majlis.draft') }}</span><a href="{{ lroute('tempah.pakej') }}" class="link-terra">{{ __('majlis.continue') }}</a></p>
        @endif
        <div class="grid gap-5 lg:grid-cols-2">
            @forelse ($events as $event)
                @php
                    $order = $event->orders->firstWhere('status', 'pending') ?? $event->orders->first();
                    $card = $cards->get($event->card);
                    $at = $event->localStart()?->locale(app()->getLocale());
                    $state = $event->active ? 'active' : ($order?->status ?? 'pending');
                @endphp
                <article class="event-card" @if ($card) data-design="{{ $card['slug'] }}" @endif>
                    @if ($card)<x-marketing.kad-thumb :card="$card" :samples="collect([$contents[$event->id]])" />@endif
                    <div>
                        <span class="event-state" data-state="{{ $state }}">{{ __("majlis.state.$state") }}</span>
                        <h2 class="t-3 mt-3">{{ $event->name }}</h2>
                        <p>{{ __("occasions.$event->type") }}<br>{{ $at ? $at->isoFormat('LL') : __('majlis.no.date') }}</p>
                        <div class="mt-4 flex flex-wrap gap-2"><a href="{{ lroute('urus', ['event' => $event]) }}" @class(['btn btn-md', 'btn-primary' => $event->active, 'btn-secondary' => ! $event->active])>{{ __('majlis.manage') }}</a>@if ($state === 'pending' && $order)<a href="{{ $order->url() }}" class="btn btn-md btn-primary">{{ __('majlis.pay') }}</a>@endif</div>
                    </div>
                </article>
            @empty
                <div class="order-box lg:col-span-2"><h2 class="t-3">{{ __('majlis.none') }}</h2><p class="mt-2 mb-6 text-muted">{{ __('majlis.none.about') }}</p><a href="{{ lroute('kad-digital') }}" class="btn btn-primary">{{ __('majlis.choose') }}</a></div>
            @endforelse
        </div>
    </section>
</x-layouts.marketing>
