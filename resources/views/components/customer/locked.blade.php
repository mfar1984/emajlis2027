@props(['event', 'title', 'about'])
{{-- Bahagian yang datang bersama kamera. --}}
<div class="d-cam">
    <div class="d-lens" aria-hidden="true"><img src="{{ asset('images/kecil-lampu.webp') }}" alt=""><i></i></div>
    <div>
        <h2>{{ $title }}</h2>
        <p>{{ $about }}</p>
        <ul>@foreach (['photos', 'seats', 'days'] as $point)<li><x-customer.icon name="tick" />{{ __("urus.camera.$point", ['n' => config('site.plans.basic.days')]) }}</li>@endforeach</ul>
        @if ($event->active && ! $event->viewer)<a class="d-btn d-pri" href="{{ lroute('urus.kamera', ['event' => $event]) }}">{{ __('urus.camera.add') }}</a>@endif
    </div>
</div>
