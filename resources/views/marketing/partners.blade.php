<x-layouts.marketing :title="__('footer.partner')" :description="__('partner.about')">
    <section class="wrap grid items-center gap-x-[6vw] gap-y-10 pt-10 pb-20 lg:grid-cols-2 lg:pt-16">
        <div>
            <h1 class="t-1">{{ __('partner.title') }}</h1>
            <p class="mt-6 mb-9 max-w-lg t-lead text-muted">{{ __('partner.about') }}</p>
            <a href="#enquiry" class="btn btn-primary">{{ __('partner.form') }}</a>
        </div>
        <img src="{{ asset('images/meja.webp') }}" alt="" class="aspect-[4/3] w-full rounded-[28px] object-cover shadow-3" fetchpriority="high">
    </section>
    <x-marketing.points text="partner" :count="3" />
    <section id="enquiry" class="wrap grid items-start gap-x-[6vw] gap-y-10 py-20 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:py-28">
        <div>
            <h2 class="t-2">{{ __('partner.form') }}</h2>
            <p class="mt-4 t-lead text-muted">{{ __('partner.form.about') }}</p>
            <p class="mt-4 t-body text-muted">{{ __('partner.terms') }}</p>
        </div>
        <x-marketing.ticket-form :kind="App\Models\Ticket::CORPORATE" :values="['subject' => __('partner.subject')]" />
    </section>
</x-layouts.marketing>
