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
                    <p>{{ $facts['kind'] }}</p>
                    <h1 data-huruf="{{ $design['font'] ?? 'klasik' }}" @class(['d-long' => mb_strlen($event->name) > 20])>{{ $event->name }}</h1>
                    <p>{{ $event->starts_at ? $facts['day'] : __('majlis.no.date') }}@if ($days !== null)<br>{{ $over ? __('urus.over') : ($days ? trans_choice('urus.days', $days, ['n' => $days]) : __('urus.today')) }}@endif</p>
                    <div class="d-row"><button type="button" class="d-btn d-key" x-on:click="$refs.kongsi.showModal()"><x-customer.icon name="share" />{{ __('urus.share') }}</button><a class="d-btn" href="{{ $card }}" target="_blank" rel="noopener"><x-customer.icon name="eye" />{{ __('urus.view') }}</a></div>
                </div>
                <dl class="d-facts">
                    @if ($facts['time'])<div><dt>{{ __('urus.fact.time') }}</dt><dd>{{ $facts['time'] }}</dd></div>@endif
                    @if ($event->venue)<div><dt>{{ __('urus.fact.venue') }}</dt><dd>{{ $event->venue }}</dd>@if ($event->address)<dd>{{ $event->address }}</dd>@endif</div>@endif
                    @if ($event->hosts)<div><dt>{{ __('urus.fact.hosts') }}</dt><dd>{{ $event->hosts }}</dd></div>@endif
                </dl>
                @if ($design)<a href="{{ $event->may('card') ? lroute('urus.kad', ['event' => $event]) : $card }}" aria-label="{{ $event->may('card') ? __('urus.edit.card') : __('urus.view') }}"><x-marketing.kad-thumb :card="$design" :samples="collect([$content])" /></a>@endif
            </div>
        </div>
        <x-customer.share :$event :$message />
    </div>
    <div class="d-in">
        @unless ($event->active)<div class="d-ban"><span>{{ __('urus.unpaid') }}</span>@if ($pending)<a class="d-btn d-pri" href="{{ $pending->url() }}">{{ __('majlis.pay') }}</a>@endif</div>@endunless
        <x-customer.verify />
        <x-customer.album-ends :$event><a class="d-btn d-pri" href="{{ lroute('urus.album', ['event' => $event]) }}">{{ __('album.see') }}</a></x-customer.album-ends>
        @php($offer = ! $event->viewer && ! $event->plan && $event->active && ! $over)
        @php($first = ! $over && $steps || $offer)
        <div @class(['d-two', 'd-solo' => ! $first])>
            @if ($first)<div>
                @if (! $over && $steps)
                    <section class="d-box">
                        <div class="d-hd"><h2 class="d-h2">{{ __('urus.steps') }}</h2><span class="d-num">{{ __('urus.steps.count', ['n' => $done, 'all' => count($steps)]) }}</span></div>
                        <div class="d-pg"><i style="width:{{ $done / count($steps) * 100 }}%"></i></div>
                        @foreach ($steps as $step)<a @class(['d-li', 'd-done' => $step['done']]) href="{{ $step['url'] }}"><span class="d-tk"><x-customer.icon name="tick" /></span><span><b>{{ __("urus.step.{$step['key']}") }}</b><small>{{ $step['about'] }}</small></span><x-customer.icon name="go" /></a>@endforeach
                    </section>
                @endif
                @if ($offer)<div class="d-mt"><x-customer.offer :$event /></div>@endif
            </div>@endif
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
                @if ($event->plan && $event->may('album'))<x-customer.camera-hours :$event />@endif
                @if ($shots->isNotEmpty())
                    <section class="d-box">
                        <div class="d-hd"><h2 class="d-h2">{{ __('album.latest') }}</h2><a class="d-lk" href="{{ lroute('urus.album', ['event' => $event]) }}">{{ __('album.see') }}</a></div>
                        <div class="d-latest">@foreach ($shots as $shot)<a href="{{ lroute('urus.album', ['event' => $event]) }}" aria-label="{{ __('album.by', ['name' => $shot->guest ?? '']) }}"><img src="{{ lroute('urus.album.fail', ['event' => $event, 'media' => $shot]) }}?small=1&amp;v={{ $shot->turned() }}" alt="" loading="lazy"></a>@endforeach</div>
                    </section>
                @endif
                @if ($waiting->isNotEmpty())
                    <section class="d-box">
                        <div class="d-hd"><h2 class="d-h2">{{ __('urus.waiting.title') }}</h2><a class="d-lk" href="{{ lroute('urus.tetamu', ['event' => $event]) }}">{{ __('urus.rsvp.open') }}</a></div>
                        @foreach ($waiting as $rsvp)<div class="d-li"><span class="d-av">{{ Str::upper(Str::substr($rsvp->name, 0, 1)) }}</span><span><b>{{ $rsvp->name }}</b><small>{{ trans_choice('urus.guest.upto', $rsvp->max, ['n' => $rsvp->max]) }}</small></span><span class="d-st" data-state="{{ $state = App\Support\Guests::state($rsvp) }}">{{ __("urus.state.$state") }}</span></div>@endforeach
                    </section>
                @endif
                @if ($tags->isNotEmpty())
                    <section class="d-box">
                        <div class="d-hd"><h2 class="d-h2">{{ __('urus.tables') }}</h2><a class="d-lk" href="{{ lroute('urus.meja', ['event' => $event]) }}">{{ __('urus.seats') }}</a></div>
                        @foreach ($tags as $tag => $row)<div class="d-tag"><span>{{ $tag }}</span><i><u style="width:{{ min(100, $row['taken'] / $row['seats'] * 100) }}%"></u></i><b>{{ $row['taken'] }}/{{ $row['seats'] }}</b></div>@endforeach
                    </section>
                @endif
                @if ($facts['programme'])
                    <section class="d-box">
                        <div class="d-hd"><h2 class="d-h2">{{ __('urus.part.programme') }}</h2>@if ($event->may('card'))<a class="d-lk" href="{{ lroute('urus.kad', ['event' => $event]) }}#programme">{{ __('urus.change') }}</a>@endif</div>
                        @foreach ($facts['programme'] as $row)<div class="d-kv"><span class="d-mu">{{ $row['time'] }}</span><b>{{ $row['what'] }}</b></div>@endforeach
                    </section>
                @endif
            </div>
        </div>
    </div>
</x-customer.dash>
