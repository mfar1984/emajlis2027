@inject('catalog', 'App\Support\CardCatalog')
<x-customer.dash :title="__('majlis.title')" at="majlis">
    <x-slot:head><style>{!! $catalog->css($cards->filter()->unique('slug')) !!}</style></x-slot:head>
    <div class="d-in">
        <div class="d-hd">
            <div><h1 class="d-h1">{{ __('majlis.title') }}</h1><p>{{ $customer->name }}</p></div>
            <div class="d-row">@if (config('site.plans.camera.on'))<a href="{{ lroute('tempah.kamera') }}" class="d-btn"><x-customer.icon name="cam" />{{ plan_name('camera') }}, RM{{ config('site.plans.camera.price') }}</a>@endif<a href="{{ lroute('kad-digital') }}" class="d-btn d-pri"><x-customer.icon name="plus" />{{ __('nav.create') }}</a></div>
        </div>
        <x-customer.verify />
        @if ($draft)
            <p class="d-ban"><span><b class="font-semibold">{{ $draft['name'] }}</b> {{ __('majlis.draft') }}</span><a href="{{ lroute('tempah.pakej') }}" class="d-btn d-pri">{{ __('majlis.continue') }}</a></p>
        @endif
        <div class="d-wall">
            @forelse ($events as $event)
                @php
                    $order = $event->orders->firstWhere('status', 'pending') ?? $event->orders->first() ?? $event->coveredBy;
                    $card = $cards[$event->id];
                    $at = $event->localStart()?->locale(app()->getLocale());
                    $state = $event->active ? 'active' : ($order?->status ?? 'pending');
                @endphp
                <article class="event-card" @if ($card) data-design="{{ $card['slug'] }}" @if ($event->card_version) style="{{ $catalog->vars($card) }}" @endif @endif>
                    @if ($card)<x-marketing.kad-thumb :card="$card" :samples="collect([$contents[$event->id]])" />@endif
                    <div>
                        <span class="event-state" data-state="{{ $state }}">{{ __("majlis.state.$state") }}</span>
                        <h2 class="d-h2 mt-3">{{ $event->name }}</h2>
                        <p>{{ __("occasions.$event->type") }}<br>{{ $at ? $at->isoFormat('LL') : __('majlis.no.date') }}</p>
                        <div class="d-row d-mt"><a href="{{ lroute('urus', ['event' => $event]) }}" @class(['d-btn', 'd-pri' => $event->active])>{{ __('majlis.manage') }}</a>@if ($state === 'pending' && $order)<a href="{{ $order->url() }}" class="d-btn d-pri">{{ __('majlis.pay') }}</a>@endif</div>
                    </div>
                </article>
            @empty
                @if ($helping->isEmpty())
                <div class="d-box"><h2 class="d-h2">{{ __('majlis.none') }}</h2><p class="d-mu">{{ __('majlis.none.about') }}</p><a href="{{ lroute('kad-digital') }}" class="d-btn d-pri d-mt">{{ __('majlis.choose') }}</a> @if (config('site.plans.camera.on'))<a href="{{ lroute('tempah.kamera') }}" class="d-btn d-mt">{{ plan_name('camera') }}</a>@endif</div>
                @endif
            @endforelse
        </div>
        @if ($helping->isNotEmpty())
            <h2 class="d-h1 d-mt">{{ __('bantu.events') }}</h2>
            <div class="d-wall d-mt">
                @foreach ($helping as $helper)
                    <a class="d-li d-tile" href="{{ lroute('urus', ['event' => $helper->event]) }}"><span class="d-av">{{ Str::upper(Str::substr($helper->event->name, 0, 1)) }}</span><span><b>{{ $helper->event->name }}</b><small>{{ __('bantu.with', ['owner' => $helper->event->customer->name]) }} {{ __("bantu.role.$helper->role") }}</small></span><x-customer.icon name="go" /></a>
                @endforeach
            </div>
        @endif
        <form method="post" action="{{ lroute('log-keluar') }}" class="d-mt">@csrf<button class="d-btn">{{ __('akaun.logout') }}</button></form>
    </div>
</x-customer.dash>
