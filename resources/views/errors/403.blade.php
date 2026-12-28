<x-layouts.marketing :title="__('error.403')" :index="false">
    <section class="wrap flex min-h-[72svh] flex-col items-start justify-center gap-8 py-24">
        <h1 class="t-1">{{ __('error.403') }}</h1>
        <a href="{{ lroute(request()->hasSession() && auth('customer')->check() ? 'majlis' : 'home') }}" class="btn btn-primary">{{ __('error.403.back') }}</a>
    </section>
</x-layouts.marketing>
