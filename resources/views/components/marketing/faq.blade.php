<section id="faq" class="tint relative isolate overflow-clip py-20 lg:py-28">
    <x-marketing.backdrop motif="bunga" class="backdrop-side" />
    <div class="wrap grid gap-x-[7vw] gap-y-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
    <h2 data-rise class="t-2 self-start lg:sticky lg:top-28">{{ __('faq.title') }}</h2>
    <div x-data="{ open: 1 }" class="border-t border-terra/25">
        @for ($n = 1; $n <= 8; $n++)
            <div class="border-b border-terra/25">
                <h3><button type="button" class="flex w-full items-center justify-between gap-6 py-5 text-left t-lead font-semibold" x-on:click="open = open === {{ $n }} ? 0 : {{ $n }}" x-bind:aria-expanded="open === {{ $n }}" aria-controls="jawapan-{{ $n }}">{{ __("faq.$n.q", plan_terms('basic')) }}
                    <svg class="shrink-0 text-terra transition-transform duration-300" x-bind:class="open === {{ $n }} && 'rotate-45'" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M11 3v16M3 11h16"/></svg></button></h3>
                <div id="jawapan-{{ $n }}" x-show="open === {{ $n }}" x-collapse><p class="max-w-[38em] pr-10 t-body pb-6 text-muted">{{ __("faq.$n.a", ['grace' => config('site.album.grace'), 'refund' => config('site.refund_days')]) }}</p></div>
            </div>
        @endfor
    </div>
    </div>
</section>
