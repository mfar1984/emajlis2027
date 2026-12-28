<x-layouts.marketing :title="__('footer.lookup')" :description="__('lookup.about')">
    <section class="wrap pt-10 pb-24 lg:pt-16">
        <div class="order-box mx-auto max-w-xl">
            @if (! $mail)
                <h1 class="t-2">{{ __('footer.lookup') }}</h1>
                <p class="mt-3 t-lead text-muted">{{ __('lookup.off') }}</p>
                <div class="mt-7 flex flex-wrap gap-3"><a href="{{ lroute('log-masuk') }}" class="btn btn-primary">{{ __('nav.login') }}</a><a href="{{ lroute('hubungi') }}" class="btn btn-secondary">{{ __('footer.contact') }}</a></div>
            @elseif ($sent)
                <h1 class="t-2">{{ __('lookup.sent') }}</h1>
                <p class="mt-3 t-lead text-muted" role="status">{{ __('lookup.sent.about') }}</p>
                <div class="mt-7 flex flex-wrap gap-3"><a href="{{ lroute('semak-tempahan') }}" class="btn btn-primary">{{ __('lookup.again') }}</a><a href="{{ lroute('hubungi') }}" class="btn btn-secondary">{{ __('footer.contact') }}</a></div>
            @else
                <h1 class="t-2">{{ __('footer.lookup') }}</h1>
                <p class="mt-3 mb-7 t-lead text-muted">{{ __('lookup.about') }}</p>
                <form method="post" action="{{ lroute('semak-tempahan') }}" class="grid gap-5">
                    @foreach (['email' => ['email', 'akaun.email', 255, 'email'], 'number' => ['text', 'lookup.number', 20, 'off']] as $field => [$type, $label, $most, $fill])
                        <label class="field">{{ __($label) }}
                            <input type="{{ $type }}" name="{{ $field }}" value="{{ $values[$field] ?? '' }}" maxlength="{{ $most }}" autocomplete="{{ $fill }}" @required($field === 'email') @if ($errors->has($field)) aria-invalid="true" @endif @if ($field === 'number' || $errors->has($field)) aria-describedby="nota-{{ $field }}" @endif>
                            @if ($errors->has($field))<span id="nota-{{ $field }}" class="font-medium text-terra-deep">{{ $errors->first($field) }}</span>
                            @elseif ($field === 'number')<span id="nota-number" class="t-small font-normal text-muted">{{ __('lookup.number.hint') }}</span>@endif
                        </label>
                    @endforeach
                    <button class="btn btn-primary w-full">{{ __('lookup.send') }}</button>
                </form>
                <p class="mt-6 text-center text-muted">{{ __('lookup.login') }} <a href="{{ lroute('log-masuk') }}" class="link-terra">{{ __('nav.login') }}</a></p>
            @endif
        </div>
    </section>
</x-layouts.marketing>
