<section id="pricing" class="relative isolate overflow-hidden py-20 lg:py-28">
    <x-marketing.backdrop :petals="14" />
    <div class="wrap">
    <h2 data-rise class="t-2 mx-auto max-w-[14em] text-center">{{ __('pricing.title') }}</h2>
    <div class="mt-14 grid gap-7 lg:mt-20 lg:grid-cols-[minmax(0,6fr)_minmax(0,5fr)_minmax(0,5fr)]">
        @foreach (config('site.plans') as $key => $plan)
            @php($featured = $key === config('site.recommended_plan'))
            <article data-rise @class(['lift flex flex-col rounded-[28px] p-7 sm:p-9', 'bg-terra text-white lg:-my-4 lg:py-13' => $featured, 'bg-white' => ! $featured])>
                <div class="flex items-center justify-between gap-3">
                    <h3 class="t-3">{{ __("pricing.$key.name") }}</h3>
                    @if ($featured)<span class="rounded-full bg-white px-3.5 py-1 t-small font-semibold text-terra">{{ __('pricing.recommended') }}</span>@endif
                </div>
                <p @class(['t-body mt-1', 'text-white/90' => $featured, 'text-muted' => ! $featured])>{{ __("pricing.$key.for") }}</p>
                <p class="mt-9 flex flex-wrap items-baseline gap-x-3">
                    @if ($key === 'corporate')<span class="t-body">{{ __('pricing.from') }}</span>@endif
                    <span class="t-price">RM{{ $plan['price'] }}</span>
                    @if ($plan['was'])<s class="text-xl opacity-70">RM{{ $plan['was'] }}</s>@endif
                </p>
                <p @class(['t-small mt-4', 'text-white/90' => $featured, 'text-muted' => ! $featured])>{{ __('pricing.once') }}</p>
                <ul class="t-body my-8 grid gap-3.5">
                    @for ($n = 1; $n <= $plan['features']; $n++)
                        <li class="flex gap-3"><x-marketing.tick @class(['mt-1', '!text-white' => $featured]) />{{ __("pricing.$key.$n", plan_terms($key)) }}</li>
                    @endfor
                </ul>
                <a href="{{ lroute($plan['route'], $plan['route'] === 'tempah' ? ['package' => $key] : []) }}" @class(['btn mt-auto', 'btn-light' => $featured, 'btn-secondary' => ! $featured])>{{ __("pricing.$key.cta") }}</a>
            </article>
        @endforeach
    </div>
    <x-marketing.camera-only class="mt-14" />
    <div class="mt-14 grid items-start gap-x-16 gap-y-6 lg:grid-cols-2">
        <div>
            <h3 class="t-body font-semibold">{{ __('pricing.pay') }}</h3>
            <ul class="mt-3 flex flex-wrap gap-2">
                @foreach (config('site.payments') as $method)<li class="rounded-lg bg-white px-3.5 py-2 shadow-1 t-small font-medium">{{ $method }}</li>@endforeach
            </ul>
        </div>
        <p class="max-w-lg t-body text-muted lg:justify-self-end">{{ __('pricing.note') }}</p>
    </div>
    </div>
</section>
