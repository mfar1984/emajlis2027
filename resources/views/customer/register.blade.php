<x-customer.account :title="__('akaun.register')" :about="__($draft ? ($draft['card'] === null ? 'gambar.register' : 'akaun.register.draft') : 'akaun.register.about')" :draft="$draft">
    <form method="post" action="{{ lroute('daftar') }}" class="mt-7 grid gap-5">
        @csrf
        <x-customer.field name="name" :label="__('akaun.name')" required maxlength="80" autocomplete="name" />
        <x-customer.field name="phone" type="tel" :label="__('akaun.phone')" required maxlength="20" autocomplete="tel" placeholder="012-345 6789" />
        <x-customer.field name="email" type="email" :label="__('akaun.email')" :hint="__('akaun.email.hint')" required maxlength="255" autocomplete="email" />
        <x-customer.field name="password" type="password" :label="__('akaun.password')" :hint="__('akaun.password.hint')" required minlength="8" maxlength="72" autocomplete="new-password" />
        <button class="btn btn-primary mt-1 w-full">{{ __('akaun.register.go') }}</button>
        <x-marketing.agree text="register" />
    </form>
    <p class="mt-5 text-center text-muted">{{ __('akaun.have') }} <a href="{{ lroute('log-masuk') }}" class="link-terra">{{ __('nav.login') }}</a></p>
</x-customer.account>
