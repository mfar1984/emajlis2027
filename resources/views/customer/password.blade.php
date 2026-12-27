<x-customer.account :title="__('akaun.set')" :about="$customer ? $customer->email : null">
    @if ($customer)
        <form method="post" action="{{ lroute('kata-laluan', ['token' => $token]) }}" class="mt-7 grid gap-5">
            @csrf
            <input type="hidden" name="username" value="{{ $customer->email }}" autocomplete="username">
            <x-customer.field name="password" type="password" :label="__('akaun.password.new')" :hint="__('akaun.password.hint')" required minlength="8" maxlength="72" autocomplete="new-password" />
            <button class="btn btn-primary w-full">{{ __('akaun.set.go') }}</button>
        </form>
    @else
        <p class="mt-3 text-muted">{{ __('akaun.set.old') }}</p>
        <a href="{{ lroute('lupa-kata-laluan') }}" class="btn btn-primary mt-6 w-full">{{ __('akaun.set.again') }}</a>
    @endif
</x-customer.account>
