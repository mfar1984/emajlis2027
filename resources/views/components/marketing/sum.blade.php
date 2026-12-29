@props(['price', 'promo' => false, 'card' => true, 'label' => null])
{{-- Jumlah, di dalam x-data="offer(...)". --}}
<dl {{ $attributes->merge(['class' => 'sum']) }} aria-live="polite">
    @if ($card)<div><dt>{{ __('nav.card') }}</dt><dd><span x-show="! plan">RM{{ $price }}</span><span x-show="plan" x-cloak><s>RM{{ $price }}</s><em>{{ __('shop.free') }}</em></span></dd></div>@endif
    <div x-show="plan" x-cloak><dt>{{ $label ?? __('camera.name') }}</dt><dd>RM<span x-text="plans[plan]"></span></dd></div>
    @if ($promo)<div x-show="off" x-cloak><dt>{{ __('promo.label') }}</dt><dd>-RM<span x-text="money(off / 100)"></span></dd></div>@endif
    <div class="total"><dt>{{ __('order.total') }}</dt><dd>RM<span x-text="money(total)">{{ $price }}</span></dd></div>
</dl>
