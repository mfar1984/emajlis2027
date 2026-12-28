<x-customer.dash :title="__('urus.account')" at="akaun">
    <div class="d-in">
        <a class="d-back" href="{{ lroute('majlis') }}"><x-customer.icon name="back" />{{ __('majlis.title') }}</a>
        <div class="d-hd"><h1 class="d-h1">{{ __('urus.account') }}</h1></div>
        <x-customer.verify />
        <form method="post" action="{{ lroute('akaun') }}" >
            @csrf
            <div class="d-pair">
            <div class="d-box d-fm">
                <x-customer.input name="name" :label="__('akaun.name')" :value="$customer->name" autocomplete="name" required />
                <x-customer.input name="phone" type="tel" :label="__('akaun.phone')" :value="$customer->phone" autocomplete="tel" required />
                <x-customer.input name="email" type="email" :label="__('akaun.email')" :value="$customer->email" autocomplete="email" required />
                <input type="hidden" name="locale_before" value="{{ $customer->locale }}">
                <label class="d-f">{{ __('nav.language') }}<select name="locale">@foreach (site_locales() as $code => $locale)<option value="{{ $code }}" @selected($code === $customer->locale)>{{ $locale['name'] }}</option>@endforeach</select></label>
            </div>
            <div class="d-box d-fm">
                <x-customer.input name="new_password" type="password" :label="__('akaun.password.new')" :hint="__('urus.password.hint')" autocomplete="new-password" />
                <x-customer.input name="password" type="password" :label="__('urus.password.current')" :hint="__('urus.password.why')" autocomplete="current-password" />
            </div>
            </div>
            <button class="d-btn d-pri d-mt">{{ __('urus.save') }}</button>
        </form>
        <form method="post" action="{{ lroute('log-keluar') }}" class="d-mt">@csrf<button class="d-btn">{{ __('akaun.logout') }}</button></form>
    </div>
</x-customer.dash>
