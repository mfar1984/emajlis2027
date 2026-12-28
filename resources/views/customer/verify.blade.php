<x-customer.account :title="__('sah.'.$state.'.title')" :about="$customer?->email">
    <p class="mt-3 text-muted">{{ __("sah.$state.about") }}</p>
    @if ($state === 'ask')
        <form method="post" action="{{ lroute('sah-emel', ['token' => $token]) }}" class="mt-6">@csrf<button class="btn btn-primary w-full">{{ __('sah.mail.action') }}</button></form>
    @else
        <a href="{{ lroute($inside ? 'majlis' : 'log-masuk') }}" class="btn btn-primary mt-6 w-full">{{ $inside ? __('majlis.open') : __('nav.login') }}</a>
    @endif
</x-customer.account>
