<section id="voices" class="mood relative isolate overflow-hidden py-24 lg:py-32">
    <x-marketing.backdrop motif="gelombang" />
    <div class="wrap">
        <h2 data-rise class="t-2 mx-auto max-w-[14em] text-center">{{ __('voice.title') }}</h2>
        <div class="mt-12 grid gap-6 lg:mt-16 lg:grid-cols-2">
            @foreach ([1 => 8, 2 => 9] as $n => $seconds)
                <article x-data="voice({{ $seconds }})" class="min-w-0 rounded-[28px] lift bg-white p-7 sm:p-10">
                    <div class="flex items-center gap-5">
                        <button type="button" x-on:click="toggle" class="grid size-16 shrink-0 place-items-center rounded-full bg-terra text-white shadow-2 transition-transform active:scale-95" x-bind:aria-label="playing ? '{{ __('voice.pause') }}' : '{{ __('voice.play') }}'" aria-label="{{ __('voice.play') }}">
                            <svg width="22" height="22" fill="currentColor" aria-hidden="true"><path x-show="! playing" d="M6 3l13 8-13 8z"/><path x-show="playing" x-cloak d="M4 3h5v16H4zM13 3h5v16h-5z"/></svg>
                        </button>
                        <div class="bars" x-bind:style="`--p:${progress * 100}%`" aria-hidden="true">@for ($i = 0; $i < 44; $i++)<i style="height:{{ round(14 + abs(sin($i * (1.1 + $n * .3)) * cos($i * .41)) * 86) }}%"></i>@endfor</div>
                        <span class="t-small" x-text="clock">0:0{{ $seconds }}</span>
                    </div>
                    <p class="t-quote mt-7">{{ __("voice.$n.text") }}</p>
                    <p class="t-body mt-5 font-semibold text-terra">{{ __("voice.$n.name") }}</p>
                </article>
            @endforeach
        </div>
        <p class="t-small mt-8 text-center text-muted">{{ __('voice.note') }}</p>
    </div>
</section>
