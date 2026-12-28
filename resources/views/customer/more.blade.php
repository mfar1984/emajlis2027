<x-customer.dash :title="__('urus.tab.urus.lagi')" :event="$event" at="urus.lagi">
    <div class="d-in">
        <div class="d-hd"><h1 class="d-h1">{{ __('urus.tab.urus.lagi') }}</h1></div>
        <div class="d-wall">
            @foreach ([
                ['screen', __('menu.wall'), __('skrin.more'), lroute('urus.skrin', ['event' => $event])],
                ['pay', __('urus.payments'), $event->plan ? __('urus.payments.camera') : __('order.card.only'), lroute('urus.bayaran', ['event' => $event])],
                ['help', __('urus.help'), __('urus.help.about'), lroute('tiket')],
                ['user', __('urus.account'), auth('customer')->user()->email, lroute('akaun')],
                ['cal', __('majlis.title'), __('urus.others'), lroute('majlis')],
            ] as [$icon, $title, $about, $url])
                <a class="d-li d-tile" href="{{ $url }}"><x-customer.icon :name="$icon" /><span><b>{{ $title }}</b><small>{{ $about }}</small></span><x-customer.icon name="go" /></a>
            @endforeach
        </div>
        <form method="post" action="{{ lroute('log-keluar') }}" class="d-mt">@csrf<button class="d-btn">{{ __('akaun.logout') }}</button></form>
    </div>
</x-customer.dash>
