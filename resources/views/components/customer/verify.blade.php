@php($me = auth('customer')->user())
{{-- Peringatan untuk mengesahkan e-mel. Ia tidak menghalang apa-apa. --}}
@if (App\Support\EmailVerification::needed($me))
    <div class="d-ban">
        <span>
            <b class="font-semibold">{{ __('sah.banner') }}</b><br>
            {{ __($me->verification_sent_at ? 'sah.banner.sent' : 'sah.banner.about', ['email' => $me->email]) }}
            @if (session('verify_error'))<br><b class="d-err" role="alert">{{ session('verify_error') }}</b>@endif
        </span>
        <span class="d-row">
            <form method="post" action="{{ lroute('sah-hantar') }}">@csrf<button class="d-btn d-pri">{{ __($me->verification_sent_at ? 'sah.again' : 'sah.send') }}</button></form>
            @unless (request()->routeIs('*.akaun'))<a class="d-btn" href="{{ lroute('akaun') }}">{{ __('sah.change') }}</a>@endunless
        </span>
    </div>
@endif
