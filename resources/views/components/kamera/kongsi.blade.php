@props(['frame'])
{{-- Kongsi satu gambar dengan frame acara. Dibuka dengan $dispatch('kongsi', { url, tone, cap }). --}}
<dialog class="km-sheet km-kongsi" x-data="kongsi(@js($frame))" x-ref="kongsi" x-on:kongsi.window="open($event.detail)" aria-labelledby="tajuk-kongsi">
    <button type="button" class="km-x" x-on:click="$refs.kongsi.close()" aria-label="{{ __('urus.close') }}"><x-kamera.ikon name="x" /></button>
    <h2 id="tajuk-kongsi">{{ __('kongsi.title') }}</h2>
    <div class="km-siap" x-bind:aria-busy="! ready && ! failed">
        <img x-show="url" x-bind:src="url || null" alt="{{ __('kongsi.preview') }}">
        <p class="km-mu" x-show="! url && ! failed">{{ __('kongsi.making') }}</p>
        <p class="km-warn" x-show="failed" role="alert">{{ __('kongsi.failed') }}</p>
    </div>
    <div class="km-tones" role="group" aria-label="{{ __('kongsi.title') }}">
        @foreach (['strip', 'framed', 'bare'] as $look)<button type="button" x-on:click="wrap('{{ $look }}')" x-bind:aria-pressed="look === '{{ $look }}'"@if ($look === 'strip') x-show="booth"@endif>{{ __("kongsi.$look") }}</button>
        @endforeach
    </div>
    <button type="button" class="km-btn" x-show="sharing" x-on:click="share" x-bind:disabled="! ready"><x-kamera.ikon name="share" />{{ __('kongsi.share') }}</button>
    <button type="button" class="km-btn km-line" x-on:click="save" x-bind:disabled="! ready"><x-kamera.ikon name="down" />{{ __('kongsi.save') }}</button>
    <p class="km-sm km-mu" role="status" x-text="note || @js(__('kongsi.about'))"></p>
</dialog>
