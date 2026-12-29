@if (! $helper)
<x-customer.account :title="__('bantu.old')" :about="__('bantu.old.about')">
    <a href="{{ lroute($customer ? 'majlis' : 'home') }}" class="btn btn-primary mt-6 w-full">{{ __($customer ? 'majlis.title' : 'upcoming.back') }}</a>
</x-customer.account>
@else
<x-customer.account :title="__('bantu.help', ['event' => $helper->event->name])" :about="__('bantu.help.about', ['owner' => $helper->event->customer->name])">
    <div class="mt-6 rounded-xl border border-ink/10 p-4"><b class="font-semibold">{{ __("bantu.role.$helper->role") }}</b><p class="mt-1 text-muted">{{ __($helper->event->camera_only ? "gambar.role.$helper->role" : "bantu.role.$helper->role.about") }}</p></div>
    @if ($own)
        <p class="mt-5 text-muted">{{ __('bantu.own') }}</p>
        <a href="{{ lroute('urus.bersama', ['event' => $helper->event]) }}" class="btn btn-primary mt-5 w-full">{{ __('bantu.title') }}</a>
    @elseif ($customer)
        <form method="post" action="{{ lroute('jemputan', ['token' => $token]) }}" class="mt-6">@csrf<button class="btn btn-primary w-full">{{ __('bantu.accept') }}</button></form>
        <p class="mt-5 text-muted">{{ __('bantu.as', ['email' => $customer->email]) }}</p>
        <form method="post" action="{{ lroute('log-keluar') }}">@csrf<button class="link-terra">{{ __('akaun.logout') }}</button></form>
    @else
        <p class="mt-5 text-muted">{{ __('bantu.account') }}</p>
        <div class="mt-5 grid gap-3"><a href="{{ lroute('daftar') }}" class="btn btn-primary w-full">{{ __('akaun.register') }}</a><a href="{{ lroute('log-masuk') }}" class="btn btn-secondary w-full">{{ __('nav.login') }}</a></div>
    @endif
</x-customer.account>
@endif
