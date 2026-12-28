<x-customer.account :title="__('akaun.forgot')" :about="$mail && ! session('sent') ? __('akaun.forgot.about') : null">
    @if (! $mail)
        <p class="mt-3 text-muted">{{ __('akaun.forgot.contact') }}</p>
        <a href="{{ lroute('tiket') }}" class="btn btn-primary mt-6 w-full">{{ __('ticket.title') }}</a>
    @elseif (session('sent'))
        <p class="mt-3 text-lg text-muted" role="status">{{ __('akaun.forgot.sent') }}</p>
    @else
        <form method="post" action="{{ lroute('lupa-kata-laluan') }}" class="mt-7 grid gap-5">
            @csrf
            <x-customer.field name="email" type="email" :label="__('akaun.email')" required maxlength="255" autocomplete="email" />
            <button class="btn btn-primary w-full">{{ __('akaun.forgot.go') }}</button>
        </form>
    @endif
    <p class="mt-5 text-center"><a href="{{ lroute('log-masuk') }}" class="link-terra">{{ __('akaun.back') }}</a></p>
</x-customer.account>
