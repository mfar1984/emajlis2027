@props(['event'])
{{-- Bila kamera dibuka dan ditutup, dan butang untuk menutup, membuka semula atau melanjutkannya. --}}
@php
    $hours = App\Support\CameraHours::of($event);
    $state = $hours['state'];
    $url = lroute('urus.album.waktu', ['event' => $event]);
@endphp
<section {{ $attributes->class('d-box') }} id="waktu" x-data="{ busy: false, sure: false }" x-on:submit="busy ? $event.preventDefault() : busy = true">
    <div class="d-hd"><h2 class="d-h2">{{ __('waktu.title') }}</h2>@if ($state !== 'undated')<span class="d-st" data-state="{{ ['open' => 'yes', 'before' => 'wait'][$state] ?? 'none' }}">{{ __("waktu.state.$state") }}</span>@endif</div>
    <p>{{ $event->cameraNote() }}</p>
    @if ($state !== 'undated' && $event->may('album', true))
        <form method="post" action="{{ $url }}" class="d-mt">
            @csrf
            <div class="d-row">
                @if ($state === 'open')
                    @foreach (App\Support\CameraHours::HOURS as $n)<button class="d-btn" name="do" value="extend" x-on:click="$refs.jam.value = {{ $n }}">{{ __('waktu.extend', ['n' => $n]) }}</button>@endforeach
                    <button class="d-btn" name="do" value="close" x-on:click="if (! sure) { $event.preventDefault(); sure = true }" x-bind:class="sure && 'd-rd'" x-text="sure ? @js(__('waktu.close.sure')) : @js(__('waktu.close'))">{{ __('waktu.close') }}</button>
                @elseif ($state === 'before' || $hours['resume'])
                    <button class="d-btn" name="do" value="open">{{ __($hours['resume'] ? 'waktu.resume' : 'waktu.open.now') }}</button>
                @else
                    @foreach (App\Support\CameraHours::HOURS as $n)<button class="d-btn" name="do" value="open" x-on:click="$refs.jam.value = {{ $n }}">{{ __('waktu.reopen', ['n' => $n]) }}</button>@endforeach
                @endif
            </div>
            <input type="hidden" name="hours" value="{{ App\Support\CameraHours::HOURS[0] }}" x-ref="jam">
        </form>
        <details class="d-mt" @if ($errors->hasAny(['from', 'until'])) open @endif>
            <summary class="d-lk">{{ __('waktu.set') }}</summary>
            <form method="post" action="{{ $url }}" class="d-mt">
                @csrf
                <div class="d-fm">
                    <x-customer.input name="from" type="datetime-local" :label="__('waktu.from')" :value="$hours['from']" required wide />
                    <x-customer.input name="until" type="datetime-local" :label="__('waktu.until')" :value="$hours['until']" required wide />
                </div>
                <p class="d-mu d-sm d-mt">{{ __('waktu.about', ['n' => config('site.camera.late_days')]) }}</p>
                <div class="d-row d-mt"><button class="d-btn d-pri" name="do" value="set">{{ __('urus.save') }}</button>@if ($hours['custom'])<button class="d-lk" name="do" value="reset" formnovalidate>{{ __('waktu.reset') }}</button>@endif</div>
            </form>
        </details>
    @endif
</section>
