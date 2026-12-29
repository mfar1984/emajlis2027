{{-- Pintu masuk kepada acara yang hanya memerlukan kamera, tanpa kad. --}}
@if (config('site.plans.camera.on'))<div {{ $attributes->merge(['class' => 'offer']) }}>
    <img src="{{ asset('images/kecil-lampu.webp') }}" alt="" loading="lazy">
    <div>
        <h2 class="t-3">{{ __('gambar.offer') }}</h2>
        <p class="mt-1 max-w-[38em] text-white/85">{{ __('gambar.offer.body') }}</p>
    </div>
    <a href="{{ lroute('tempah.kamera') }}" class="btn btn-light max-lg:mx-6 max-lg:mb-6 lg:mr-7">{{ __('gambar.offer.cta', ['name' => plan_name('camera'), 'price' => config('site.plans.camera.price')]) }}</a>
</div>@endif
