@props(['title', 'about' => null, 'draft' => null])
{{-- Borang akaun. Semasa menempah, kad pelanggan kekal di sebelah borang. --}}
<x-layouts.marketing :title="$title" :index="false">
    <section class="wrap pt-6 pb-24">
        @if ($draft)<div class="mx-auto max-w-[60rem]"><x-customer.steps :at="2" :first="$draft['card'] === null ? __('gambar.step') : null" /></div>@endif
        <div @class(['account-grid' => $draft, 'mx-auto max-w-lg' => ! $draft])>
            <div class="order-box">
                <h1 class="t-2">{{ $title }}</h1>
                @if ($about)<p class="mt-2 text-muted">{{ $about }}</p>@endif
                @error('session')<p class="mt-4 font-semibold text-terra-deep" role="alert">{{ $message }}</p>@enderror
                {{ $slot }}
            </div>
            @if ($draft)<aside class="order-view" aria-label="{{ __($draft['card'] === null ? 'gambar.step' : 'tempah.your.card') }}"><x-customer.mine :draft="$draft" /></aside>@endif
        </div>
    </section>
</x-layouts.marketing>
