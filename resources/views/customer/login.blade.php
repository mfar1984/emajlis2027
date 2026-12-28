<x-customer.account :title="__('nav.login')" :about="__($draft ? 'akaun.login.draft' : 'akaun.login.about')" :draft="$draft">
    <form method="post" action="{{ lroute('log-masuk') }}" class="mt-7 grid gap-5">
        @csrf
        <x-customer.field name="email" type="email" :label="__('akaun.email')" required maxlength="255" autocomplete="username" />
        <x-customer.field name="password" type="password" :label="__('akaun.password')" required maxlength="255" autocomplete="current-password" />
        <a href="{{ lroute('lupa-kata-laluan') }}" class="link-terra -mt-2 justify-self-start">{{ __('akaun.forgot') }}</a>
        <button class="btn btn-primary w-full">{{ __('nav.login') }}</button>
    </form>
    <p class="mt-5 text-center text-muted">{{ __('akaun.none') }} <a href="{{ lroute('daftar') }}" class="link-terra">{{ __('akaun.register') }}</a></p>
</x-customer.account>
