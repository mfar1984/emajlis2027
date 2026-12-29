@php
    use App\Models\Order;
    use App\Models\OrderItem;
    use App\Notifications\Receipt;

    $locale = app()->getLocale();
    $state = $order->status === Order::PENDING && $payment && request()->boolean('back') ? 'checking' : $order->status;
    $date = $order->event->starts_at?->setTimezone(config('admin.timezone'))->locale($locale);
@endphp
<x-layouts.marketing :title="__('receipt.title', ['number' => $order->number])" :index="false">
    <section class="wrap pt-10 pb-24">
        <div class="order-box mx-auto max-w-xl">
            <p class="text-muted">{{ __('receipt.title', ['number' => $order->number]) }}</p>
            <h1 class="t-2 mt-1 mb-3">{{ $order->event->name }}</h1>
            <p class="text-muted">{{ __("occasions.{$order->event->type}") }}@if ($date), {{ $date->isoFormat('LL') }}@endif</p>
            <p class="mt-6 rounded-2xl bg-cream p-4 font-semibold" role="status">{{ __("receipt.state.$state") }}</p>
            @if (request()->boolean('error'))
                <p class="mt-3 text-terra-deep" role="alert">{{ __('receipt.error') }}</p>
            @elseif ($order->status === Order::PENDING && $payment?->detail)
                <p class="mt-3 text-terra-deep">{{ __('receipt.failed') }}</p>
            @endif
            <dl class="sum mt-6">
                @foreach ($order->items as $item)
                    <div><dt>{{ $item->label($locale) }}</dt><dd>@if ($item->price < $item->list_price)<s>{{ Receipt::money($item->list_price) }}</s> <em>{{ __('receipt.free') }}</em>@else{{ Receipt::money($item->price) }}@endif</dd></div>
                @endforeach
                @if ($order->discount)
                    <div><dt>{{ __('receipt.discount') }}</dt><dd>-{{ Receipt::money($order->discount) }}</dd></div>
                @endif
                @if ($order->promo_code)
                    <div><dt>{{ __('promo.line', ['code' => $order->promo_code]) }}</dt><dd>-{{ Receipt::money($order->promo_discount) }}</dd></div>
                @endif
                <div class="total"><dt>{{ __('receipt.total') }}</dt><dd>{{ Receipt::money($order->total) }}</dd></div>
            </dl>
            @if ($order->takesCode())
                <form method="post" action="{{ lroute('tempahan.kod', ['token' => $order->token]) }}" class="mt-6">
                    <label for="kod" class="font-semibold">{{ __('promo.have') }}</label>
                    <div class="code">
                        <input id="kod" name="code" value="{{ $code }}" required maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false" @if ($codeError) aria-invalid="true" aria-describedby="nota-kod" @endif>
                        <button class="btn btn-secondary">{{ __('promo.apply') }}</button>
                    </div>
                    @if ($codeError)<p id="nota-kod" class="mt-2 font-medium text-terra-deep" role="alert">{{ $codeError }}</p>@endif
                </form>
            @endif
            @if ($canPay)
                <form method="post" action="{{ lroute('tempahan.bayar', ['token' => $order->token]) }}" class="mt-6">
                    <button class="btn btn-primary w-full">{{ __('receipt.pay', ['total' => Receipt::money($order->total)]) }}</button>
                </form>
                <p class="mt-3 t-small text-muted">{{ __('receipt.methods', ['methods' => implode(', ', config('site.payments'))]) }}</p>
                <x-marketing.agree text="order" class="mt-2" />
            @elseif ($order->status === Order::PENDING)
                <p class="mt-6 text-muted">{{ __('receipt.contact') }}</p>
            @elseif ($order->status === Order::PAID)
                @if ($qr)
                    <h2 class="t-3 mt-8 text-center">{{ __('gambar.ready') }}</h2>
                    <p class="mt-1 mb-4 text-center text-muted">{{ __($order->event->cameraOpen() ? 'gambar.now' : 'gambar.opens', ['date' => $date?->isoFormat('D MMMM')]) }}</p>
                    <x-customer.qr-code :event="$order->event" :$qr btn="btn btn-secondary" main="btn btn-primary" />
                @endif
                <a href="{{ lroute('majlis') }}" @class(['btn mt-6 w-full', $qr ? 'btn-secondary' : 'btn-primary'])>{{ __('majlis.open') }}</a>
            @endif
        </div>
    </section>
</x-layouts.marketing>
