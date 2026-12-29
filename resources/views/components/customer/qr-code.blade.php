@props(['event', 'qr', 'btn' => 'd-btn', 'main' => 'd-btn d-pri'])
{{-- Kod QR kamera, pautannya dan fail PNG untuk poster. Dipakai pada halaman tempahan dan dashboard. --}}
<div x-data="qrkod(@js($qr), @js($event->slug))">
    <svg class="mx-auto block w-full max-w-72 rounded-2xl bg-white" viewBox="-2 -2 {{ $qr['size'] + 4 }} {{ $qr['size'] + 4 }}" role="img" aria-label="{{ __('gambar.qr') }}"><path fill="#1c1917" d="{{ $qr['path'] }}"/></svg>
    <p class="mt-3 text-center text-sm break-all">{{ preg_replace('#^https?://#', '', $event->cameraUrl()) }}</p>
    <div class="mt-4 flex flex-wrap justify-center gap-2">
        <button type="button" class="{{ $main }}" x-on:click="save">{{ __('gambar.qr.save') }}</button>
        <button type="button" class="{{ $btn }}" x-data="copy(@js($event->cameraUrl()))" x-on:click="run"><span x-text="done ? @js(__('jemput.copied')) : @js(__('gambar.link'))" aria-live="polite">{{ __('gambar.link') }}</span></button>
        <a class="{{ $btn }}" href="https://wa.me/?text={{ rawurlencode(__('gambar.message', ['name' => $event->name], $event->locale)."\n".$event->cameraUrl()) }}" target="_blank" rel="noopener">WhatsApp</a>
        {{ $slot }}
    </div>
</div>
