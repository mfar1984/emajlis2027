@use('App\Models\Rsvp')
@inject('catalog', 'App\Support\CardCatalog')
@php
    $edit = $event->may('guests', true);
    $send = $edit && $event->active;
    $states = ['yes', 'maybe', 'wait', 'unsent', 'no'];
    // Bentuk tunggal dan jamak, kerana jumlahnya berubah di pelayar.
    $many = fn (string $key) => [trans_choice($key, 1), trans_choice($key, 2)];
    $text = [
        'token' => csrf_token(), 'locale' => app()->getLocale(), 'member' => __('jemput.member'), 'send' => __('urus.send'), 'remind' => __('urus.remind'), 'failed' => __('urus.guest.failed'),
        'state' => collect($states)->mapWithKeys(fn ($state) => [$state => __("urus.state.$state")]),
        'people' => $many('urus.people'), 'upto' => $many('urus.guest.upto'), 'count' => $many('urus.guest.count'), 'opened' => $many('urus.queue.opened'), 'late' => $many('urus.guest.todo.wait.about'),
        'todo' => ['unsent' => $many('urus.guest.todo.unsent'), 'wait' => $many('urus.guest.todo.wait'), 'seat' => $many('urus.guest.todo.seat')],
        'if' => __('urus.guest.if'), 'over' => __('urus.guest.over'), 'more' => __('urus.guest.more.names'), 'shown' => __('urus.guest.shown'), 'at' => __('urus.queue.at'), 'dot' => __('urus.guest.dot'),
        'with' => __('urus.guest.with'), 'alone' => __('urus.guest.alone'), 'not' => __('urus.guest.not'), 'table' => __('urus.table'), 'notable' => __('urus.guest.notable'), 'nophone' => __('urus.guest.nophone'),
        'sent' => __('urus.guest.sent'), 'now' => __('urus.guest.sent.now'), 'answered' => __('urus.guest.answered'), 'open' => __('urus.guest.open.row'),
        'legend' => ['yes' => __('urus.rsvp.yes'), 'maybe' => __('urus.rsvp.wait'), 'open' => __('urus.guest.open'), 'free' => __('urus.guest.free')],
        'queue' => ['unsent' => __('urus.queue.unsent'), 'wait' => __('urus.queue.wait'), 'done' => __('urus.queue.done')],
    ];
@endphp
<x-customer.dash :title="__('urus.tab.urus.tetamu')" :event="$event" at="urus.tetamu">
    <x-slot:head>@if ($design)<style>{!! $catalog->css([$design]) !!}</style>@endif</x-slot:head>
    <div class="d-guests" x-data="tetamu(@js($rows), @js(['store' => lroute('urus.tetamu', ['event' => $event]), 'limit' => $event->guest_limit, 'edit' => $edit, 'messages' => $messages]), @js($text))">
        <div class="d-hero d-ramai" @if ($design) data-design="{{ $design['slug'] }}" @endif>
            <div class="d-in">
                <div>
                    <p class="d-siapa" data-huruf="{{ $design['font'] ?? 'klasik' }}">{{ $event->name }}</p>
                    <h1><b x-text="num(total.yes)">{{ $rows->where('state', 'yes')->sum('pax') }}</b> {{ __('urus.rsvp.coming') }}</h1>
                    <p x-show="rows.length" x-text="whole"></p>
                    <div class="d-row">
                        @if ($edit)<button type="button" class="d-btn d-key" x-on:click="add"><x-customer.icon name="plus" />{{ __('urus.guest.add') }}</button>
                        <button type="button" class="d-btn" x-on:click="$refs.had.showModal()">{{ $event->guest_limit ? __('urus.limit.change', ['n' => number_format($event->guest_limit)]) : __('urus.limit.set') }}</button>@endif
                    </div>
                </div>
                @if ($design)<x-marketing.kad-thumb :card="$design" :samples="collect([$content])" aria-hidden="true" />@endif
                <div class="d-titik" x-show="dots.length" x-cloak>
                    <div aria-hidden="true"><template x-for="(dot, i) in dots" x-bind:key="i"><i x-bind:data-k="dot"></i></template></div>
                    <p><template x-for="[kind, n] in legend" x-bind:key="kind"><span x-bind:data-k="kind" x-text="text.legend[kind].replace(':n', num(n))"></span></template><em x-show="per > 1" x-text="text.dot.replace(':n', per)"></em></p>
                </div>
            </div>
        </div>
        <div class="d-in">
            <x-customer.guest-tabs :$event at="list" />
            @if ($rows->isEmpty())<div class="d-box d-nil" x-show="! rows.length"><h2 class="d-h2">{{ __('urus.guest.none') }}</h2>@if ($edit)<p>{{ __('urus.guest.none.about') }}</p>@endif</div>@endif
            @if ($edit && ! $event->isOver())
            <section class="d-kerja" x-show="@js($send) && (of('unsent').length || of('wait').length) || @js($event->may('tables')) && total.unseated" x-cloak>
                <h2 class="d-h2">{{ __('urus.guest.todo') }}</h2>
                <ul>
                    @if ($send)
                    <li x-show="of('unsent').length"><b x-text="num(of('unsent').length)"></b><span><span x-text="many(text.todo.unsent, of('unsent').length)"></span><small x-text="names(of('unsent'))"></small></span><button type="button" class="d-btn d-pri" x-on:click="start('unsent')">{{ __('urus.send') }}</button></li>
                    <li x-show="of('wait').length"><b x-text="num(of('wait').length)"></b><span><span x-text="many(text.todo.wait, of('wait').length)"></span><small x-show="due.length" x-text="due.length ? many(text.late, due[0].days) : ''"></small></span><button type="button" class="d-btn" x-show="due.length" x-on:click="start('wait')">{{ __('urus.remind') }}</button></li>
                    @endif
                    @if ($event->may('tables'))<li x-show="total.unseated"><b x-text="num(total.unseated)"></b><span><span x-text="many(text.todo.seat, total.unseated)"></span><small>{{ __('urus.guest.todo.seat.about') }}</small></span><a class="d-btn" href="{{ lroute('urus.meja', ['event' => $event]) }}">{{ __('urus.seats') }}</a></li>@endif
                </ul>
            </section>
            @endif
            <div x-show="rows.length" @if ($rows->isEmpty()) x-cloak @endif>
                <div class="d-chips" role="group" aria-label="{{ __('urus.guest.reply') }}">
                    <button type="button" x-on:click="filter('')" x-bind:aria-pressed="state === ''">{{ __('urus.all') }} <span x-text="num(rows.length)"></span></button>
                    @foreach ($states as $state)<button type="button" x-show="of('{{ $state }}').length || state === '{{ $state }}'" x-on:click="filter('{{ $state }}')" x-bind:aria-pressed="state === '{{ $state }}'">{{ __("urus.state.$state") }} <span x-text="num(of('{{ $state }}').length)"></span></button>@endforeach
                </div>
                <div class="d-tl">
                    <label class="d-cari"><x-customer.icon name="find" /><input class="d-q" type="search" x-model="find" x-on:input="most = 60" placeholder="{{ __('urus.find') }}" aria-label="{{ __('urus.find') }}"></label>
                    <select class="d-q" x-model="sort" aria-label="{{ __('urus.guest.sort') }}">@foreach (['new', 'name', 'pax', 'state'] as $sort)<option value="{{ $sort }}">{{ __("urus.guest.sort.$sort") }}</option>@endforeach</select>
                    <a class="d-btn" href="{{ lroute('urus.tetamu.csv', ['event' => $event]) }}"><x-customer.icon name="down" />Excel</a>
                </div>
                <div class="d-rupa">
                    <p class="d-mu" role="status" x-text="many(text.count, shown.length)"></p>
                    <div role="group" aria-label="{{ __('urus.guest.view') }}">@foreach (['kad', 'senarai'] as $view)<button type="button" x-on:click="look('{{ $view }}')" x-bind:aria-pressed="view === '{{ $view }}'">{{ __("urus.guest.view.$view") }}</button>@endforeach</div>
                </div>
            </div>
            <div class="d-dua" x-bind:data-beside="beside && rows.length > 0">
                <div>
                    <template x-if="view === 'kad'"><div class="d-buku">
                        <template x-for="row in page" x-bind:key="row.id">
                            <article x-bind:data-state="row.state">
                                @if ($edit)<button type="button" class="d-buka" x-bind:data-row="row.id" x-on:click="edit(row)" x-bind:aria-label="text.open.replace(':name', () => row.name)"></button>@endif
                                <div><span class="d-muka" aria-hidden="true"><template x-for="(face, i) in faces(row)" x-bind:key="i"><i x-text="face"></i></template></span><span class="d-pil" x-bind:data-state="row.state" x-text="text.state[row.state]"></span></div>
                                <h3 x-text="row.name"></h3>
                                <p x-text="row.pax ? company(row) : row.state === 'no' ? text.not : many(text.upto, row.max)"></p>
                                <template x-if="row.wish"><blockquote x-text="row.wish"></blockquote></template>
                                <footer><small x-text="note(row)"></small>@if ($send)<x-customer.guest-send />@endif</footer>
                            </article>
                        </template>
                    </div></template>
                    <template x-if="view === 'senarai'"><div class="d-jadual">
                        <div class="d-kepala" aria-hidden="true" x-show="page.length"><span>{{ __('urus.csv.family') }}</span><span>{{ __('urus.guest.head.who') }}</span><span>{{ __('urus.guest.head.pax') }}</span><span>{{ __('urus.csv.table') }}</span><span>{{ __('urus.guest.reply') }}</span></div>
                        <template x-for="row in page" x-bind:key="row.id">
                            <div class="d-baris" x-bind:data-now="beside && now === row.id">
                                @if ($edit)<button type="button" class="d-buka" x-bind:data-row="row.id" x-on:click="edit(row)" x-bind:aria-label="text.open.replace(':name', () => row.name)"></button>@endif
                                <span><b x-text="row.name"></b><small x-text="row.phone || text.nophone"></small></span>
                                <span x-text="row.pax ? company(row) : ''"></span>
                                <span><b x-show="row.pax" x-text="row.pax"></b><small x-text="row.pax ? ` / ${row.max}` : row.state === 'no' ? '' : many(text.upto, row.max)"></small></span>
                                <span x-bind:data-none="! row.table" x-text="row.table || (row.unseated ? text.notable : '')"></span>
                                <span class="d-pil" x-bind:data-state="row.state" x-text="text.state[row.state]"></span>
                                @if ($send)<x-customer.guest-send />@endif
                            </div>
                        </template>
                    </div></template>
                    <p class="d-nil" x-show="rows.length && ! shown.length" x-cloak>{{ __('urus.guest.nomatch') }}</p>
                    <p class="d-lagi" x-show="shown.length > most" x-cloak><span class="d-mu" x-text="text.shown.replace(':n', num(most)).replace(':all', num(shown.length))"></span><button type="button" class="d-btn" x-on:click="most += 60">{{ __('urus.guest.next') }}</button></p>
                </div>
                @if ($edit)
                <div class="d-sebelah">
                    <p class="d-nil" x-show="beside && ! now" x-cloak>{{ __('urus.guest.pick') }}</p>
                    {{-- Satu borang sahaja: ia duduk di sebelah senarai pada skrin lebar, dan menjadi helaian pada telefon. --}}
                    <dialog class="d-sheet" x-ref="borang" x-on:click.self="$el.matches(':modal') && shut()" x-on:close="if (! $el.open) now = null" aria-labelledby="tajuk-borang">
                        <button type="button" class="d-ib d-close" x-on:click="shut" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
                        <h2 id="tajuk-borang" tabindex="-1" x-text="form.id ? form.title : @js(__('urus.guest.add'))">{{ __('urus.guest.add') }}</h2>
                        <p class="d-mu" x-text="when(form) || @js(__('urus.guest.about'))"></p>
                        <p class="d-ban d-bad d-mt" role="alert" x-show="error" x-text="error" x-cloak></p>
                        <div class="d-ban d-mt" role="alert" x-show="held !== null" x-cloak><span>{{ __('urus.guest.held') }}</span><button type="button" class="d-lk" x-on:click="drop">{{ __('urus.guest.drop') }}</button></div>
                        @if ($send)<template x-if="form.id"><div class="d-mt"><x-customer.guest-send row="form" /></div></template>@endif
                        <form method="post" x-bind:action="form.save" x-on:submit.prevent="keep($event)" class="d-mt">
                            @csrf
                            <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
                            <div class="d-fm">
                                <label class="d-f d-w">{{ __('urus.guest.name') }}<input type="text" name="name" x-model="form.name" required maxlength="80" autocomplete="off"></label>
                                <label class="d-f">{{ __('urus.guest.phone') }}<input type="tel" name="phone" x-model="form.phone" autocomplete="off" placeholder="012-345 6789"></label>
                                <label class="d-f">{{ __('urus.guest.max') }}<input type="number" name="max" x-model.number="form.max" min="1" max="{{ Rsvp::MOST }}" required></label>
                            </div>
                            <fieldset class="d-mt">
                                <legend class="d-f">{{ __('urus.guest.reply') }}</legend>
                                <div class="d-jawab">@foreach (['yes', 'maybe', 'wait', 'no'] as $reply)<label><input type="radio" name="reply" value="{{ $reply }}" x-model="form.reply"><span>{{ __("urus.state.$reply") }}</span></label>@endforeach</div>
                            </fieldset>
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
                            <p class="d-mt" x-show="form.table"><span class="d-mu">{{ __('urus.csv.table') }}:</span> <b x-text="form.table"></b></p>
                            <template x-if="form.wish"><label class="d-sw d-mt"><span><b x-text="`“${form.wish}”`"></b><small>{{ __('urus.guest.wish.remove') }}</small></span><input type="checkbox" role="switch" name="no_wish" value="1" x-model="form.unwish"></label></template>
                            <div class="d-row d-mt"><button class="d-btn d-pri" x-bind:disabled="busy">{{ __('urus.save') }}</button><button class="d-btn" value="again" x-show="! form.id" x-bind:disabled="busy">{{ __('urus.guest.again') }}</button><template x-if="form.id"><button type="button" class="d-btn" x-data="copy('')" x-on:click="text = form.url; run()"><x-customer.icon name="copy" /><span x-text="done ? @js(__('jemput.copied')) : @js(__('urus.guest.link'))"></span></button></template></div>
                        </form>
                        <template x-if="form.id"><button type="button" class="d-lk d-rd" x-bind:disabled="busy" x-on:click="sure ? remove() : sure = true" x-text="sure ? @js(__('urus.guest.sure')) : @js(__('urus.guest.remove'))"></button></template>
                    </dialog>
                </div>
                @endif
            </div>
        </div>

        @if ($send)
        <dialog class="d-sheet" x-ref="giliran" x-on:click.self="$el.close()" x-on:close="queue = null" aria-labelledby="tajuk-giliran">
            <template x-if="queue"><div>
                <button type="button" class="d-ib d-close" x-on:click="$refs.giliran.close()" aria-label="{{ __('urus.close') }}"><x-customer.icon name="x" /></button>
                <h2 id="tajuk-giliran" x-text="turn ? text.queue[queue.kind] : text.queue.done"></h2>
                <p class="d-mu" role="status" x-text="turn ? text.at.replace(':n', queue.at + 1).replace(':all', queue.ids.length) : many(text.opened, queue.opened)"></p>
                <div class="d-pg d-mt"><i x-bind:style="`width:${queue.at / queue.ids.length * 100}%`"></i></div>
                <template x-if="turn"><div>
                    <p class="d-h2 d-mt" x-text="turn.name"></p>
                    <p class="d-mu" x-text="turn.phone || @js(__('urus.queue.nophone'))"></p>
                    <p class="d-buih" x-text="message"></p>
                    <form class="d-row d-mt" method="post" x-bind:action="turn.send" target="_blank" x-on:submit="sent(turn, true)">@csrf<button class="d-btn d-pri"><x-customer.icon name="share" />{{ __('urus.queue.open') }}</button><button type="button" class="d-btn" x-on:click="queue.at++">{{ __('urus.queue.skip') }}</button></form>
                    <p class="d-hint d-mt">{{ __('urus.queue.about') }}</p>
                </div></template>
                <template x-if="! turn"><button type="button" class="d-btn d-pri d-wide d-mt" x-on:click="$refs.giliran.close()">{{ __('urus.queue.back') }}</button></template>
            </div></template>
        </dialog>
        @endif

        @if ($edit)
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
        <p class="d-toast" role="status" x-show="said" x-text="said" x-transition.opacity x-cloak></p>
    </div>
</x-customer.dash>
