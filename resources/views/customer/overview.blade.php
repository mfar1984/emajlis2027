@inject('catalog', 'App\Support\CardCatalog')
@php
    $days = $event->daysLeft();
    $over = $event->isOver();
    $done = count(array_filter($steps, fn ($step) => $step['done']));
    $card = $event->active ? $event->url() : lroute('urus.pratonton', ['event' => $event]);
@endphp
<x-customer.dash :title="$event->name" :event="$event" at="urus">
    <x-slot:head>@if ($design)<style>{!! $catalog->css([$design]) !!}</style>@endif</x-slot:head>
    <div x-data>
        <div class="d-hero" @if ($design) data-design="{{ $design['slug'] }}" @endif>
            <div class="d-in">
                <div>
                    <p>{{ $content['kind'] }}</p>
                    <h1 data-huruf="{{ $design['font'] ?? 'klasik' }}" @class(['d-long' => mb_strlen($event->name) > 20])>{{ $event->name }}</h1>
                    <p>{{ $event->starts_at ? $content['day'] : __('majlis.no.date') }}@if ($days !== null)<br>{{ $over ? __('urus.over') : ($days ? __('urus.days', ['n' => $days]) : __('urus.today')) }}@endif</p>
                    <div class="d-row"><button type="button" class="d-btn d-key" x-on:click="$refs.kongsi.showModal()"><x-customer.icon name="share" />{{ __('urus.share') }}</button><a class="d-btn" href="{{ $card }}" target="_blank" rel="noopener"><x-customer.icon name="eye" />{{ __('urus.view') }}</a></div>
                </div>
                @if ($design)<a href="{{ lroute('urus.kad', ['event' => $event]) }}" aria-label="{{ __('urus.edit.card') }}"><x-marketing.kad-thumb :card="$design" :samples="collect([$content])" /></a>@endif
            </div>
        </div>
        <x-customer.share :$event :$message />
    </div>
    <div class="d-in">
        @unless ($event->active)<div class="d-ban"><span>{{ __('urus.unpaid') }}</span>@if ($pending)<a class="d-btn d-pri" href="{{ $pending->url() }}">{{ __('majlis.pay') }}</a>@endif</div>@endunless
        <div class="d-two">
            <div>
                @unless ($over)
                    <section class="d-box">
                        <div class="d-hd"><h2 class="d-h2">{{ __('urus.steps') }}</h2><span class="d-num">{{ __('urus.steps.count', ['n' => $done, 'all' => count($steps)]) }}</span></div>
                        <div class="d-pg"><i style="width:{{ $done / count($steps) * 100 }}%"></i></div>
                        @foreach ($steps as $step)<a @class(['d-li', 'd-done' => $step['done']]) href="{{ $step['url'] }}"><span class="d-tk"><x-customer.icon name="tick" /></span><span><b>{{ __("urus.step.{$step['key']}") }}</b><small>{{ $step['about'] }}</small></span><x-customer.icon name="go" /></a>@endforeach
                    </section>
                @endunless
                @if (! $event->plan && $event->active && ! $over)<div @class(['d-mt' => ! $over])><x-customer.offer :$event /></div>@endif
            </div>
            <div>
                <section class="d-box">
                    <div class="d-hd"><h2 class="d-h2">RSVP</h2><a class="d-lk" href="{{ lroute('urus.tetamu', ['event' => $event]) }}">{{ __('urus.rsvp.open') }}</a></div>
                    <p class="d-big">{{ $totals['yes'] }} <small>{{ $totals['limit'] ? __('urus.rsvp.limit', ['n' => $totals['limit']]) : __('urus.rsvp.coming') }}</small></p>
                    <div class="d-bar" aria-hidden="true">@foreach (['yes', 'open', 'no'] as $part)@if ($totals[$part])<i class="{{ $part }}" style="flex:{{ $totals[$part] }}"></i>@endif @endforeach @unless ($totals['yes'] + $totals['open'] + $totals['no'])<i style="flex:1"></i>@endunless</div>
                    <div class="d-lg"><span class="d-st" data-state="yes">{{ __('urus.rsvp.yes', ['n' => $totals['yes']]) }}</span><span class="d-st" data-state="wait">{{ __('urus.rsvp.wait', ['n' => $totals['open']]) }}</span><span class="d-st" data-state="no">{{ __('urus.rsvp.no', ['n' => $totals['no']]) }}</span></div>
                </section>
                <section class="d-box">
                    <h2 class="d-h2">{{ __('urus.latest') }}</h2>
                    @forelse ($latest as $rsvp)
                        <div class="d-li"><span class="d-av">{{ Str::upper(Str::substr($rsvp->name, 0, 1)) }}</span><span><b>{{ $rsvp->name }}, {{ $rsvp->reply === 'no' ? Str::lower(__('urus.state.no')) : __('jemput.coming', ['n' => $rsvp->pax]) }}</b><small>{{ $rsvp->wish ? "“{$rsvp->wish}”" : $rsvp->answered_at->locale(app()->getLocale())->diffForHumans() }}</small></span></div>
                    @empty
                        <p class="d-mu d-mt">{{ __('urus.latest.none') }}</p>
                    @endforelse
                </section>
            </div>
        </div>
    </div>
</x-customer.dash>
