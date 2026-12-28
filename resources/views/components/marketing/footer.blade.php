@php($site = config('site'))
@php($detail = fn (string $key) => $site[$key] ?: __("footer.todo.$key"))
<footer class="bg-cocoa pt-20 pb-28 text-white lg:pb-12">
    <div class="wrap">
        <div class="grid gap-x-10 gap-y-12 sm:grid-cols-2 lg:grid-cols-[1.8fr_1fr_1fr_1fr_1.3fr]">
            <div class="sm:col-span-2 lg:col-span-1">
                <x-marketing.logo class="!text-2xl" dark />
                <p class="mt-4 max-w-xs text-white/75">{{ __('footer.tagline') }}</p>
                <address class="mt-7 grid gap-1 t-small text-white/75 not-italic"><span>{{ $detail('company') }}</span><span>{{ $detail('ssm') }}</span><span class="whitespace-pre-line">{{ $detail('address') }}</span><span class="mt-3">{{ $detail('email') }}</span><span>{{ $detail('whatsapp') }}</span><span>{{ $detail('hours') }}</span>@foreach (['tiktok' => 'TikTok', 'instagram' => 'Instagram', 'facebook' => 'Facebook'] as $key => $label)@if ($site[$key])<a href="{{ $site[$key] }}" class="underline">{{ $label }}</a>@endif @endforeach</address>
            </div>
            @foreach ([
                'product' => ['nav.card' => 'kad-digital', 'menu.features' => '#features', 'nav.pricing' => '#pricing', 'nav.demo' => '#demo'],
                'help' => ['nav.how' => '#how', 'faq.title' => '#faq', 'footer.lookup' => 'semak-tempahan'],
                'company' => ['nav.corporate' => 'korporat', 'footer.partner' => 'rakan-niaga', 'footer.contact' => 'hubungi'],
                'legal' => ['footer.terms' => 'terma-syarat', 'footer.privacy' => 'polisi-privasi', 'footer.refund' => 'polisi-bayaran-balik'],
            ] as $group => $links)
                <nav class="foot" aria-label="{{ __("footer.$group") }}">
                    <h2>{{ __("footer.$group") }}</h2>
                    @foreach ($links as $label => $to)<a href="{{ $to[0] === '#' ? lroute('home').$to : lroute($to) }}">{{ __($label) }}</a>@endforeach
                </nav>
            @endforeach
        </div>
        <div class="mt-16 flex flex-wrap items-center justify-between gap-x-10 gap-y-4 border-t border-white/20 pt-7 t-small text-white/75">
            <p>© {{ date('Y') }} {{ $site['name'] }}. {{ __('footer.chip') }}</p>
            <x-marketing.languages class="lang-up" />
        </div>
        <details class="mt-4 t-small text-white/75"><summary class="min-h-11 cursor-pointer py-3">{{ __('footer.credits') }}</summary><p class="pb-4">{{ __('footer.credits.body') }} @foreach ($site['credits'] as $credit)<a href="{{ $credit['url'] }}" class="underline">{{ $credit['name'] }}</a>@if (! $loop->last), @endif @endforeach. <a href="https://creativecommons.org/licenses/by/2.0/" class="underline">CC BY 2.0</a></p></details>
    </div>
</footer>
@if (request()->routeIs('*.home'))
<div x-data="buybar" x-bind:data-on="on" class="buybar lg:hidden" x-bind:inert="! on">
    <p class="mr-auto leading-tight"><b class="text-lg font-semibold">RM{{ config('site.plans.basic.price') }}</b><br><span class="t-small text-muted">{{ __('bar.once') }}</span></p>
    <a href="{{ lroute('tempah') }}" class="btn btn-primary btn-md">{{ __('nav.create') }}</a>
</div>
@endif
<x-marketing.help />
