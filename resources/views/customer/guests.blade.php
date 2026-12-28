@use('App\Models\Rsvp')
@php
    $edit = $event->may('guests', true);
    $left = $totals['limit'] ? max(0, $totals['limit'] - $totals['yes']) : null;
    // Borang yang ditolak oleh pelayan dibuka semula dengan apa yang sudah ditaip.
    $wrong = $errors->isNotEmpty() && ! $errors->hasAny(['guest_limit', 'open_max']);
    $again = $wrong ? ['id' => old('id') ? (int) old('id') : null, 'name' => (string) old('name'), 'phone' => (string) old('phone'), 'max' => (int) old('max', 4), 'reply' => (string) old('reply', 'wait'), 'people' => array_values((array) old('people', []))] : null;
@endphp
<x-customer.dash :title="__('urus.tab.urus.tetamu')" :event="$event" at="urus.tetamu">
    <div class="d-in d-guests" x-data="tetamu(@js($rows), @js($again), @js(['store' => lroute('urus.tetamu', ['event' => $event]), 'member' => __('jemput.member')]))">
        <div class="d-hd"><h1 class="d-h1"><span class="d-tel">{{ __('urus.tab.urus.tetamu') }}</span><span class="d-pc">{{ __('urus.guest.list') }}</span></h1>@if ($edit)<button type="button" class="d-btn d-pri" x-on:click="add"><x-customer.icon name="plus" />{{ __('urus.guest.add') }}</button>@endif</div>
        <x-customer.guest-tabs :$event at="list" />
        <div class="d-sum">
            <p class="d-big">{{ $totals['yes'] }} <small>{{ __('urus.rsvp.coming') }}</small></p>
            @if ($edit)<button type="button" class="d-lk" x-on:click="$refs.had.showModal()">{{ $totals['limit'] ? __('urus.limit.change', ['n' => $totals['limit']]) : __('urus.limit.set') }}</button>@endif
            @if ($totals['limit'])<div class="d-bar" aria-hidden="true"><i class="yes" style="flex:{{ $totals['yes'] }}"></i><i style="flex:{{ $left }}"></i></div>@endif
            <div class="d-lg d-mu">@if ($left !== null)<span>{{ trans_choice('urus.limit.left', $left, ['n' => $left]) }}</span>@endif<span>{{ trans_choice('urus.families', $totals['families'], ['n' => $totals['families']]) }}</span>@if ($totals['waiting'])<span>{{ __('urus.waiting', ['n' => $totals['waiting']]) }}</span>@endif</div>
        </div>
        @if ($rows->isEmpty())
            <div class="d-box d-nil"><h2 class="d-h2">{{ __('urus.guest.none') }}</h2>@if ($edit)<p>{{ __('urus.guest.none.about') }}</p>@endif</div>
        @else
            <div class="d-tl"><input class="d-q" type="search" x-model="find" placeholder="{{ __('urus.find') }}" aria-label="{{ __('urus.find') }}"><a class="d-btn" href="{{ lroute('urus.tetamu.csv', ['event' => $event]) }}"><x-customer.icon name="down" />Excel</a></div>
            <div class="d-chips">
                <button type="button" x-on:click="state = ''" x-bind:aria-pressed="state === ''">{{ __('urus.all') }} {{ $rows->count() }}</button>
                @foreach (['yes', 'maybe', 'wait', 'unsent', 'no'] as $state)@if ($n = $rows->where('state', $state)->count())<button type="button" x-on:click="state = '{{ $state }}'" x-bind:aria-pressed="state === '{{ $state }}'">{{ __("urus.state.$state") }} {{ $n }}</button>@endif @endforeach
            </div>
            <div class="d-gt">
                <template x-for="row in shown" x-bind:key="row.id">
                    <div>
                        <button type="button" x-on:click="edit(row)" @disabled(! $edit)>
                            <b x-text="row.name"></b>
                            <small x-text="row.pax ? row.people.filter((p) => p.coming).map((p) => p.name).join(', ') : (row.max === 1 ? @js(trans_choice('urus.guest.upto', 1)) : @js(trans_choice('urus.guest.upto', 2))).replace(':n', row.max)"></small>
                            <small x-text="row.table ? @js(__('urus.table')).replace(':name', row.table) : (row.pax ? (row.pax === 1 ? @js(trans_choice('urus.people', 1)) : @js(trans_choice('urus.people', 2))).replace(':n', row.pax) : '')"></small>
                            <span class="d-st" x-bind:data-state="row.state" x-text="@js(collect(['yes', 'maybe', 'no', 'wait', 'unsent'])->mapWithKeys(fn ($state) => [$state => __("urus.state.$state")]))[row.state]"></span>
                        </button>
                        @if ($edit)<form method="post" x-bind:action="row.send" target="_blank" x-on:submit="sent(row)">
                            @csrf
                            @if ($event->active)<button class="d-btn" x-bind:class="row.state === 'unsent' && 'd-pri'" x-show="['wait', 'unsent'].includes(row.state)" x-bind:aria-label="`${row.state === 'unsent' ? @js(__('urus.send')) : @js(__('urus.remind'))} ${row.name}`"><x-customer.icon name="share" /><span x-text="row.state === 'unsent' ? @js(__('urus.send')) : @js(__('urus.remind'))"></span></button>@endif
                        </form>@endif
                    </div>
                </template>
                <p class="d-nil" x-show="! shown.length" x-cloak>{{ __('urus.guest.nomatch') }}</p>
            </div>
        @endif

        @if ($edit)
        <dialog class="d-sheet" x-ref="borang" x-on:click.self="$el.close()" aria-labelledby="tajuk-borang">
            <button type="button" class="d-ib d-close" x-on:click="$refs.borang.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
            <h2 id="tajuk-borang" x-text="form.id ? form.name : @js(__('urus.guest.add'))">{{ __('urus.guest.add') }}</h2>
            <p class="d-mu">{{ __('urus.guest.about') }}</p>
            @if ($wrong)<p class="d-ban d-bad d-mt" role="alert" x-show="form.again">{{ $errors->first() }}</p>@endif
            <form method="post" x-bind:action="form.save" class="d-mt">
                @csrf
                <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
                <input type="hidden" name="id" x-bind:value="form.id ?? ''">
                <div class="d-fm">
                    <label class="d-f d-w">{{ __('urus.guest.name') }}<input type="text" name="name" x-model="form.name" required maxlength="80" autocomplete="off"></label>
                    <label class="d-f">{{ __('urus.guest.phone') }}<input type="tel" name="phone" x-model="form.phone" autocomplete="off" placeholder="012-345 6789"></label>
                    <label class="d-f">{{ __('urus.guest.max') }}<input type="number" name="max" x-model.number="form.max" min="1" max="{{ Rsvp::MOST }}" required></label>
                    <label class="d-f d-w">{{ __('urus.guest.reply') }}<select name="reply" x-model="form.reply">@foreach (['wait', 'yes', 'maybe', 'no'] as $reply)<option value="{{ $reply }}">{{ __("urus.state.$reply") }}</option>@endforeach</select></label>
                </div>
                <fieldset class="d-mt" x-show="form.reply !== 'no'">
                    <legend class="d-f">{{ __('urus.guest.people') }}</legend>
                    <small class="d-hint" style="margin-bottom:10px">{{ __('urus.guest.people.about') }}</small>
                    <div class="d-who" x-show="['yes', 'maybe'].includes(form.reply)"><input type="hidden" name="lead" x-bind:value="form.lead ? 1 : 0"><input type="checkbox" x-model="form.lead" x-bind:aria-label="form.name"><span x-text="form.name"></span></div>
                    <template x-for="(person, i) in form.people" x-bind:key="person.key">
                        <div class="d-who">
                            <input type="hidden" x-bind:name="`people[${i}][coming]`" x-bind:value="person.coming ? 1 : 0">
                            <input type="checkbox" x-model="person.coming" x-show="['yes', 'maybe'].includes(form.reply)" x-bind:aria-label="person.name">
                            <input class="d-q" type="text" x-bind:name="`people[${i}][name]`" x-model="person.name" maxlength="80" autocomplete="off" x-bind:placeholder="member(i)" x-bind:aria-label="member(i)">
                            <button type="button" class="d-ib" x-on:click="form.people.splice(i, 1)" x-bind:aria-label="@js(__('jemput.remove')).replace(':n', i + 2)"><x-customer.icon name="x" /></button>
                        </div>
                    </template>
                    <button type="button" class="d-btn" x-show="form.people.length + 1 < form.max" x-on:click="more"><x-customer.icon name="plus" />{{ __('jemput.add') }}</button>
                </fieldset>
                <template x-if="form.wish"><label class="d-sw d-mt"><span><b x-text="`“${form.wish}”`"></b><small>{{ __('urus.guest.wish.remove') }}</small></span><input type="checkbox" role="switch" name="no_wish" value="1"></label></template>
                <div class="d-row d-mt"><button class="d-btn d-pri">{{ __('urus.save') }}</button><template x-if="form.url"><button type="button" class="d-btn" x-data="copy('')" x-on:click="text = form.url; run()"><x-customer.icon name="copy" /><span x-text="done ? @js(__('jemput.copied')) : @js(__('urus.guest.link'))"></span></button></template></div>
            </form>
            <template x-if="form.id"><form method="post" x-bind:action="form.save" x-data="{ sure: false }">@csrf<input type="hidden" name="_method" value="DELETE"><button type="button" class="d-lk d-rd" x-show="! sure" x-on:click="sure = true">{{ __('urus.guest.remove') }}</button><button class="d-lk d-rd" x-show="sure">{{ __('urus.guest.sure') }}</button></form></template>
        </dialog>

        <dialog class="d-sheet" x-ref="had" x-on:click.self="$el.close()" aria-labelledby="tajuk-had" @if ($errors->hasAny(['guest_limit', 'open_max'])) x-init="$el.showModal()" @endif>
            <button type="button" class="d-ib d-close" x-on:click="$refs.had.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
            <h2 id="tajuk-had">{{ __('urus.limit') }}</h2>
            <form method="post" action="{{ lroute('urus.tetamu.had', ['event' => $event]) }}" class="d-mt">
                @csrf
                <div class="d-fm"><x-customer.input name="guest_limit" type="number" min="1" max="10000" wide :label="__('urus.limit.total')" :value="$event->guest_limit" :hint="__('urus.limit.about')" /><x-customer.input name="open_max" type="number" min="1" :max="Rsvp::MOST" wide required :label="__('urus.limit.open')" :value="$event->open_max" :hint="__('urus.limit.open.about')" /></div>
                <button class="d-btn d-pri d-wide d-mt">{{ __('urus.save') }}</button>
            </form>
        </dialog>
        @endif
    </div>
</x-customer.dash>
