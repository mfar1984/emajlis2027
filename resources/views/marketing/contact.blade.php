<x-layouts.marketing :title="__('footer.contact')" :description="__('contact.about')">
    <section class="wrap grid items-start gap-x-[7vw] gap-y-10 pt-10 pb-24 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:pt-16">
        <div>
            <h1 class="t-1">{{ __('footer.contact') }}</h1>
            <p class="mt-4 mb-9 max-w-md t-lead text-muted">{{ __('contact.about') }}</p>
            <h2 class="t-3 mb-2">{{ __('contact.direct') }}</h2>
            <x-marketing.company />
            <p class="mt-7"><a href="{{ lroute('semak-tempahan') }}" class="link-terra">{{ __('footer.lookup') }}</a></p>
        </div>
        <div>
            <h2 class="t-3 mb-4">{{ __('contact.form') }}</h2>
            <x-marketing.ticket-form />
        </div>
    </section>
</x-layouts.marketing>
