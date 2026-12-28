@php
    use App\Models\Order;
    use App\Notifications\Receipt;
@endphp
<x-customer.dash :title="__('urus.payments')" :event="$event" at="urus.bayaran">
    <div class="d-in">
        <x-customer.back :$event :title="__('urus.payments')" />
        <div class="d-wall">
        @forelse ($orders as $order)
            <section class="d-box">
                <div class="d-hd"><h2 class="d-h2">{{ __('receipt.title', ['number' => $order->number]) }}</h2><span class="d-st" data-state="{{ ['paid' => 'yes', 'pending' => 'wait'][$order->status] ?? 'no' }}">{{ __("majlis.state.$order->status") }}</span></div>
                @foreach ($order->items as $item)
                    <div class="d-kv"><span>{{ $item->label(app()->getLocale()) }}</span><span>@if ($item->price < $item->list_price)<s class="d-mu">{{ Receipt::money($item->list_price) }}</s> <b>{{ __('receipt.free') }}</b>@else<b>{{ Receipt::money($item->price) }}</b>@endif</span></div>
                @endforeach
                @if ($order->discount)<div class="d-kv"><span>{{ $order->staff_id ? __('receipt.discount') : __('urus.credit') }}</span><b>-{{ Receipt::money($order->discount) }}</b></div>@endif
                @if ($order->promo_code)<div class="d-kv"><span>{{ __('promo.line', ['code' => $order->promo_code]) }}</span><b>-{{ Receipt::money($order->promo_discount) }}</b></div>@endif
                <div class="d-kv d-total"><b>{{ __('receipt.total') }}</b><b>{{ Receipt::money($order->total) }}</b></div>
                @if ($order->paid_at)<p class="d-mu">{{ __('urus.paid.on', ['date' => $order->paid_at->setTimezone(config('admin.timezone'))->locale(app()->getLocale())->isoFormat('LL')]) }}</p>@endif
                <a @class(['d-btn d-mt', 'd-pri' => $order->status === Order::PENDING]) href="{{ $order->url() }}">{{ __($order->status === Order::PENDING ? 'majlis.pay' : 'receipt.open') }}</a>
            </section>
        @empty
            <p class="d-nil">{{ __('urus.payments.none') }}</p>
        @endforelse
        @if (! $event->plan && $event->active)<x-customer.offer :$event />@endif
        </div>
    </div>
</x-customer.dash>
