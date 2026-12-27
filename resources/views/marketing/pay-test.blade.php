@php($open = $purchase['status'] === 'created')
<x-layouts.marketing :title="__('ujian.title')" :index="false">
    <section class="wrap pt-10 pb-24">
        <div class="order-box mx-auto max-w-lg">
            <p class="w-fit rounded-full bg-ink px-4 py-1 t-small font-semibold text-white">{{ __('ujian.badge') }}</p>
            <h1 class="t-2 mt-4">{{ __('ujian.title') }}</h1>
            <p class="mt-2 text-muted">{{ __('ujian.about') }}</p>
            <dl class="sum mt-6"><div><dt>{{ __('receipt.title', ['number' => '']) }}</dt><dd>{{ $purchase['reference'] }}</dd></div><div class="total"><dt>{{ __('receipt.total') }}</dt><dd>{{ App\Notifications\Receipt::money($purchase['purchase']['total']) }}</dd></div></dl>
            @if ($open)
                <form method="post" class="mt-6 grid gap-3">
                    <button name="jawapan" value="bayar" class="btn btn-primary w-full">{{ __('ujian.pay') }}</button>
                    <button name="jawapan" value="gagal" class="btn btn-secondary w-full">{{ __('ujian.fail') }}</button>
                    <button name="jawapan" value="batal" class="link-terra mt-1 justify-self-center">{{ __('ujian.cancel') }}</button>
                </form>
            @else
                <a href="{{ $purchase['cancel_redirect'] }}" class="btn btn-primary mt-6 w-full">{{ __('receipt.open') }}</a>
            @endif
        </div>
    </section>
</x-layouts.marketing>
