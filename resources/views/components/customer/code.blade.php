{{-- Kod promo dalam borang pembelian di dashboard. --}}
<label {{ $attributes->merge(['class' => 'd-f d-mt']) }}>{{ __('promo.optional') }}
    <input name="code" value="{{ old('code') }}" class="d-code" maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false" @error('code') aria-invalid="true" @enderror>
    @error('code')<span class="d-err" role="alert">{{ $message }}</span>@else<small>{{ __('promo.next') }}</small>@enderror
</label>
