@props(['event'])
@php($credit = config('site.card_credit') ? intdiv($event->cardPaid(), 100) : 0)
<div class="d-box d-offer"><img src="{{ asset('images/kecil-lampu.webp') }}" alt="" loading="lazy"><div><h2 class="d-h2">{{ __('urus.offer') }}</h2><p>{{ __('urus.offer.about', ['price' => max(0, config('site.plans.basic.price') - $credit)]) }}</p><a class="d-btn" href="{{ lroute('urus.kamera', ['event' => $event]) }}">{{ __('urus.camera.add') }}</a></div></div>
