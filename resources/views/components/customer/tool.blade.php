@props(['id'])
{{-- Satu alat dalam Studio. Tanpa JavaScript, semua alat dipaparkan satu demi satu. --}}
<section class="d-alat" id="{{ $id }}" x-show="tab === '{{ $id }}'">
    <div class="d-alat-hd"><h2 class="d-h2">{{ __("studio.part.$id") }}</h2>@isset(App\Support\CardLook::GROUPS[$id])<button type="button" class="d-lk" x-show="touched('{{ $id }}')" x-cloak x-on:click="reset('{{ $id }}')">{{ __('studio.reset.one') }}</button>@endisset</div>
    {{ $slot }}
</section>
