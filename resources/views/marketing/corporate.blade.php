@php($plan = config('site.plans.corporate'))
<x-layouts.marketing :title="__('nav.corporate')" :description="__('corp.about')">
    <section class="wrap grid items-center gap-x-[6vw] gap-y-10 pt-10 pb-20 lg:grid-cols-2 lg:pt-16">
        <div>
            <h1 class="t-1">{{ __('corp.title') }}</h1>
            <p class="mt-6 mb-9 max-w-lg t-lead text-muted">{{ __('corp.about') }}</p>
            <a href="#quote" class="btn btn-primary">{{ __('corp.form') }}</a>
        </div>
        <img src="{{ asset('images/dewan-malam.webp') }}" alt="" class="aspect-[4/3] w-full rounded-[28px] object-cover shadow-3" fetchpriority="high">
    </section>
    <x-marketing.points text="corp" :count="4" />
    <section id="quote" class="wrap grid items-start gap-x-[6vw] gap-y-12 py-20 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:py-28">
        <div class="rounded-[28px] bg-terra p-7 text-white shadow-2 sm:p-9">
            <h2 class="t-3">{{ __('pricing.corporate.name') }}</h2>
            <p class="mt-7 flex flex-wrap items-baseline gap-x-3"><span class="t-body">{{ __('pricing.from') }}</span><span class="t-price">RM{{ $plan['price'] }}</span></p>
            <p class="mt-4 t-small text-white/90">{{ __('pricing.once') }}</p>
            <ul class="mt-8 grid gap-3.5 t-body">
                @foreach ([1, 4, 3] as $n)<li class="flex gap-3"><x-marketing.tick class="mt-1 !text-white" />{{ __("pricing.corporate.$n", plan_terms('corporate')) }}</li>@endforeach
            </ul>
        </div>
        <div>
            <h2 class="t-2">{{ __('corp.form') }}</h2>
            <p class="mt-3 mb-7 t-lead text-muted">{{ __('corp.form.about') }}</p>
            <x-marketing.ticket-form :kind="App\Models\Ticket::CORPORATE" :values="['subject' => __('corp.subject')]" />
        </div>
    </section>
</x-layouts.marketing>
