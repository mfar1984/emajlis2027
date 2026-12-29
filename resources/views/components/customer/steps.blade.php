@props(['at', 'first' => null])
{{-- Kedudukan pelanggan dalam tempahan: kad, akaun, bayaran. --}}
<ol class="steps" aria-label="{{ __('tempah.steps') }}">
    @foreach (['card', 'account', 'pay'] as $step)
        <li @class(['done' => $loop->iteration < $at]) @if ($loop->iteration === $at) aria-current="step" @endif><i aria-hidden="true">@if ($loop->iteration < $at)<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M4 10.5l4 4L16.5 6"/></svg>@else{{ $loop->iteration }}@endif</i>{{ $first && $loop->first ? $first : __("tempah.step.$step") }}</li>
    @endforeach
</ol>
