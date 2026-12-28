<x-layouts.marketing :title="__('ticket.title')" :description="__('ticket.about')">
    <section class="wrap pt-10 pb-24">
        <div class="mx-auto max-w-2xl">
            @if ($sent)
                <div class="order-box" role="status">
                    <h1 class="t-2 mb-3">{{ __('ticket.sent') }}</h1>
                    <p class="text-lg text-muted">{{ __($mail ? 'ticket.sent.email' : 'ticket.sent.soon') }}</p>
                    <a href="{{ lroute('home') }}" class="btn btn-primary mt-7">{{ __('upcoming.back') }}</a>
                </div>
            @else
                <h1 class="t-2">{{ __('ticket.title') }}</h1>
                <p class="mt-3 mb-8 text-lg text-muted">{{ __('ticket.about') }}</p>
                <x-marketing.ticket-form :$values :$errors />
            @endif
        </div>
    </section>
</x-layouts.marketing>
