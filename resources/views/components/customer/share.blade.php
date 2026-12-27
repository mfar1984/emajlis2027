@props(['event', 'message'])
{{-- Pautan umum. Untuk RSVP mengikut keluarga, setiap keluarga menerima pautannya sendiri di halaman Tetamu. --}}
<dialog class="d-sheet" x-ref="kongsi" x-on:click.self="$el.close()" aria-labelledby="tajuk-kongsi">
    <button type="button" class="d-ib d-close" x-on:click="$refs.kongsi.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
    <h2 id="tajuk-kongsi">{{ __('urus.share') }}</h2>
    @if ($event->active)
        <p class="d-mu">{{ __('urus.share.about', ['n' => $event->open_max]) }}</p>
        <div class="d-link" x-data="copy(@js($event->url()))"><span>{{ $event->url() }}</span><button type="button" class="d-btn" x-on:click="run"><x-customer.icon name="copy" /><span x-text="done ? @js(__('jemput.copied')) : @js(__('urus.copy'))" aria-live="polite">{{ __('urus.copy') }}</span></button></div>
        <div class="d-row">
            <a class="d-btn d-pri" href="https://wa.me/?text={{ rawurlencode($message) }}" target="_blank" rel="noopener"><x-customer.icon name="share" />{{ __('urus.share.whatsapp') }}</a>
            <a class="d-btn" href="{{ lroute('urus.tetamu', ['event' => $event]) }}">{{ __('urus.share.families') }}</a>
        </div>
    @else
        <p class="d-mu d-mt">{{ __('urus.unpaid') }}</p>
    @endif
</dialog>
