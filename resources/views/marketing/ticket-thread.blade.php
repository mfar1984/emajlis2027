@php
    use App\Models\Ticket;

    $locale = app()->getLocale();
    $time = fn ($at) => $at->setTimezone(config('admin.timezone'))->locale($locale)->isoFormat('LL, LT');
@endphp
<x-layouts.marketing :title="__('ticket.number', ['number' => $ticket->number])" :index="false">
    <section class="wrap pt-10 pb-24">
        <div class="mx-auto max-w-2xl">
            <p class="text-muted">{{ __('ticket.number', ['number' => $ticket->number]) }}</p>
            <h1 class="t-2 mt-1 mb-6 wrap-anywhere">{{ $ticket->subject }}</h1>
            <div class="grid gap-4">
                @foreach ($messages as $message)
                    <article @class(['talk', 'talk-us' => $message->from_staff])>
                        <p class="mb-2 flex flex-wrap justify-between gap-x-4 t-small text-muted"><b class="text-ink">{{ $message->from_staff ? config('site.name') : $ticket->name }}</b><time datetime="{{ $message->created_at->toIso8601String() }}">{{ $time($message->created_at) }}</time></p>
                        <p class="wrap-anywhere whitespace-pre-line">{{ $message->body }}</p>
                    </article>
                @endforeach
            </div>
            <div id="latest" class="order-box mt-6">
                @if ($sent)
                    <p class="mb-4 font-semibold" role="status">{{ __('ticket.sent.reply') }}</p>
                @elseif ($ticket->status === Ticket::RESOLVED)
                    <p class="mb-4 text-muted">{{ __('ticket.resolved') }}</p>
                @endif
                <form method="post" action="{{ lroute('tiket.papar', ['token' => $ticket->token]) }}" class="grid gap-4">
                    <x-marketing.field name="body" :value="$body" :$errors :label="__('ticket.more')" area required maxlength="4000" />
                    <button class="btn btn-primary w-full">{{ __('ticket.send') }}</button>
                </form>
            </div>
        </div>
    </section>
</x-layouts.marketing>
