@php($line = fn (string $text) => Str::inlineMarkdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]))
<x-layouts.marketing :title="$policy['title']" :description="$policy['short'][0]">
    <article class="wrap pt-10 pb-24 lg:pt-16">
        <h1 class="t-1">{{ $policy['title'] }}</h1>
        <p class="mt-4 text-muted">{{ __('policy.updated', ['date' => Illuminate\Support\Carbon::parse($date)->locale(app()->getLocale())->isoFormat('LL')]) }}</p>
        <div class="mt-10 grid items-start gap-x-[6vw] gap-y-10 lg:grid-cols-[17rem_minmax(0,44rem)]">
            <nav class="policy-nav" aria-label="{{ __('policy.contents') }}">
                <h2>{{ __('policy.contents') }}</h2>
                @foreach ($policy['parts'] as $id => $part)<a href="#{{ $id }}">{{ $part[0] }}</a>@endforeach
                <a href="#company">{{ __('policy.company') }}</a>
            </nav>
            <div class="policy">
                <ul class="policy-short">@foreach ($policy['short'] as $text)<li>{!! $line($text) !!}</li>@endforeach</ul>
                @foreach ($policy['parts'] as $id => $part)
                    <section id="{{ $id }}">
                        <h2>{{ $part[0] }}</h2>
                        @foreach (array_slice($part, 1) as $block)
                            @if (is_array($block))<ul>@foreach ($block as $text)<li>{!! $line($text) !!}</li>@endforeach</ul>@else<p>{!! $line($block) !!}</p>@endif
                        @endforeach
                    </section>
                @endforeach
                <section id="company">
                    <h2>{{ __('policy.company') }}</h2>
                    <x-marketing.company />
                    <p>{{ __('policy.ask') }} <a href="{{ lroute('hubungi') }}">{{ __('footer.contact') }}</a></p>
                </section>
            </div>
        </div>
    </article>
</x-layouts.marketing>
