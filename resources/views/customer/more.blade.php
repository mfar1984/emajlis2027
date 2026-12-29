<x-customer.dash :title="__('urus.tab.urus.lagi')" :event="$event" at="urus.lagi">
    <div class="d-in">
        <div class="d-hd"><h1 class="d-h1">{{ __('urus.tab.urus.lagi') }}</h1></div>
        <div class="d-wall">
            @foreach (array_filter([
                $event->viewer && ! ($event->may('screen') && $event->hall_display) ? null : ['screen', __('menu.wall'), __('skrin.more'), lroute('urus.skrin', ['event' => $event])],
                App\Support\Recap::offered($event) && $event->may('video') ? ['play', __('video.title'), __('video.more'), lroute('urus.video', ['event' => $event])] : null,
                $event->viewer ? null : ['team', __('bantu.title'), __('bantu.more'), lroute('urus.bersama', ['event' => $event])],
                $event->viewer ? null : ['pay', __('urus.payments'), $event->plan ? __('urus.payments.camera') : __('order.card.only'), lroute('urus.bayaran', ['event' => $event])],
                ['help', __('urus.help'), __('urus.help.about'), lroute('tiket')],
                ['user', __('urus.account'), auth('customer')->user()->email, lroute('akaun')],
                ['cal', __('majlis.title'), __('urus.others'), lroute('majlis')],
            ]) as [$icon, $title, $about, $url])
                <a class="d-li d-tile" href="{{ $url }}"><x-customer.icon :name="$icon" /><span><b>{{ $title }}</b><small>{{ $about }}</small></span><x-customer.icon name="go" /></a>
            @endforeach
        </div>
        @if ($event->viewer)
            <section class="d-box d-mt">
                <h2 class="d-h2">{{ __('bantu.helping', ['owner' => $event->customer->name]) }}</h2>
                <p class="d-mu"><b class="font-semibold">{{ __("bantu.role.{$event->viewer->role}") }}.</b> {{ __($event->camera_only ? "gambar.role.{$event->viewer->role}" : "bantu.role.{$event->viewer->role}.about") }}</p>
                <form method="post" action="{{ lroute('urus.keluar', ['event' => $event]) }}" x-data="{ sure: false }">@csrf<button class="d-lk d-rd" x-on:click="if (! sure) { $event.preventDefault(); sure = true }" x-text="sure ? @js(__('bantu.leave.sure')) : @js(__('bantu.leave'))">{{ __('bantu.leave') }}</button></form>
            </section>
        @endif
        <form method="post" action="{{ lroute('log-keluar') }}" class="d-mt">@csrf<button class="d-btn">{{ __('akaun.logout') }}</button></form>
    </div>
</x-customer.dash>
