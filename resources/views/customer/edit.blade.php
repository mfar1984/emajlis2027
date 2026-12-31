@inject('catalog', 'App\Support\CardCatalog')
@php
    use App\Support\CardLook;

    $at = $event->localStart();
    $locked = $cards->reject($fits);
    $preview = $urls['preview'];
    // Kad yang aktif mungkin memakai rupa lama rekaannya, dan "asal" di sini bermaksud rupa itu.
    $all = $catalog->everything()->merge($cards->only($event->card ?? ''));
    // Alat di sebelah kiri. Tab yang dibuka juga menentukan bahagian kad yang ditunjukkan.
    $tools = [
        ['design' => 'design', 'font' => 'font', 'back' => 'back-photo', 'colour' => 'colour', 'open' => 'open', 'seal' => 'seal'],
        ['names' => 'lines', 'invite' => 'invite', 'programme' => 'clock', 'gallery' => 'gallery', 'wishes' => 'help', 'song' => 'song', 'place' => 'pin', 'show' => 'eye'],
    ];
    $wedding = $catalog->types()[$event->type] === 'wedding';
    $verses = collect($wedding ? CardLook::VERSES : ['couple', 'short'])->mapWithKeys(fn (string $verse) => [$verse => ['greeting' => $verse === 'short' ? null : __('jemput.greeting', locale: $event->locale), 'invite' => __("jemput.verse.$verse", locale: $event->locale)]]);
    $content = app(App\Support\Invitation::class)->content($event);
@endphp
<x-dynamic-component :component="$frame" :title="__('urus.tab.urus.kad')" :event="$event" at="urus.kad">
    <x-slot:head>
        @vite('resources/css/huruf.css')
        <style>{!! $catalog->css($cards) !!} @foreach ($all as $slug => $card)@if ($card['motif'] !== 'none').corak-{{ $slug }}{--corak:{!! $card['motif'] !!}}@endif @endforeach</style>
    </x-slot:head>
    <form class="d-studio" method="post" action="{{ $urls['save'] }}" x-data="studio(@js([
        'look' => (object) CardLook::all($event), 'blank' => CardLook::DEFAULTS, 'groups' => CardLook::GROUPS, 'now' => $state, 'most' => CardLook::PHOTOS,
        'designs' => $cards->map(fn (array $card) => ['font' => $card['face'], 'scene' => (bool) $card['scene'], 'opening' => $card['opening'], 'seal' => $card['seal'], 'mark' => $card['mark'], 'seal_colour' => $card['seal_colour'], 'art' => (bool) $card['art'], 'fall' => $card['scene'] || isset($card['motion']['jatuh']), 'thumb' => $card['thumb'], 'disc' => $catalog->scene($card)['seal'] ?? null]),
        'verses' => $verses, 'initials' => $content['initials'], 'programme' => $event->programme ?? [], 'gift' => $event->gift_on, 'card' => $event->card, 'once' => $once,
        'wishes' => $wishes->map(fn ($rsvp) => ['id' => $rsvp->id, 'name' => $rsvp->name, 'wish' => $rsvp->wish, 'hidden' => $rsvp->wish_hidden_at !== null]), 'wishUrl' => $urls['wish'],
        'text' => ['saving' => __('urus.saving'), 'saved' => __('urus.saved'), 'wrong' => __('urus.wrong'), 'lost' => __('urus.lost'), 'reset' => __('studio.reset.done'), 'full' => __('studio.gallery.full', ['n' => CardLook::PHOTOS]), 'unreadable' => __('studio.error.read')],
    ]))" x-bind:data-design="card" data-design="{{ $event->card }}" x-on:input="later" x-on:change="later" x-on:submit.prevent="save()" x-on:keydown.window="keys">
        @csrf
        <div class="d-studio-hd">
            <h1 class="d-h1">{{ __('urus.tab.urus.kad') }}</h1><span class="d-save" role="status" x-bind:data-state="state" x-text="note"></span>
            <button type="button" class="d-btn d-kecil" x-on:click="undo" x-bind:disabled="! past.length" aria-label="{{ __('studio.undo') }}" title="{{ __('studio.undo') }}"><x-customer.icon name="undo" /></button>
            <button type="button" class="d-btn d-kecil" x-on:click="redo" x-bind:disabled="! ahead.length" aria-label="{{ __('studio.redo') }}" title="{{ __('studio.redo') }}"><x-customer.icon name="redo" /></button>
            <button type="button" class="d-btn" x-on:click="reset()" x-bind:disabled="! touched()">{{ __('studio.reset') }}</button>
            <a class="d-btn d-pri" href="{{ $preview }}?closed=1" target="_blank" rel="noopener">{{ __('urus.view') }}</a>
        </div>
        <div class="d-studio-pg" style="{{ $state['palette'] ?? '' }}" x-bind:style="palette">
            <nav class="d-rel" aria-label="{{ __('studio.tools') }}">
                @foreach ($tools as $group)
                    @unless ($loop->first)<hr>@endunless
                    @foreach ($group as $id => $icon)<a href="#{{ $id }}" x-on:click.prevent="go('{{ $id }}')" x-bind:aria-current="tab === '{{ $id }}' ? 'true' : null" x-bind:data-silap="bad.includes('{{ $id }}')"><x-customer.icon :name="$icon" /><span>{{ __("studio.tab.$id") }}</span></a>@endforeach
                @endforeach
            </nav>
            <div class="d-panel" x-ref="panel">
                <x-customer.tool id="design">
                    @if ($once)<p class="d-mu d-mb">{{ __('urus.cards.once') }}</p>@endif
                    <div class="d-cards">
                        @foreach ($cards as $card)
                            <label>
                                @unless ($fixed)<input type="radio" name="card" value="{{ $card['slug'] }}" x-model="card" @checked($card['slug'] === $event->card) @if ($fits($card)) x-bind:disabled="fixed" @else disabled @endif @if ($once) x-on:click="confirm(@js(__('urus.cards.confirm'))) || $event.preventDefault()" @endif>@endunless
                                <x-marketing.kad-thumb :card="$card" :samples="collect([[...$catalog->personal($card, ['type' => $event->type, 'type_name' => $event->type_name, 'name' => $event->name, 'date' => $at?->toDateString(), 'venue' => $event->venue]), 'photo' => null]])" />
                                <b>{{ $catalog->name($card) }}</b>@unless ($fixed)<small>{{ $event->plan ? __('receipt.free') : "RM{$card['price']}" }}</small>@endunless
                            </label>
                        @endforeach
                    </div>
                    <p class="d-mu d-mt" x-show="fixed" @unless ($fixed) x-cloak @endunless>{{ __('studio.fixed') }} @if ($event->active && ! $event->viewer)<a class="d-lk" href="{{ lroute('urus.kamera', ['event' => $event]) }}">{{ __('urus.camera.add') }}</a>@endif</p>
                    <span class="d-err" data-ralat="card"></span>
                    @if ($locked->isNotEmpty())<p class="d-mu d-mt">{{ __('urus.cards.locked') }} @if ($event->active && ! $event->viewer)<a class="d-lk" href="{{ lroute('urus.kamera', ['event' => $event]) }}">{{ __('urus.camera.add') }}</a>@endif</p>@endif
                    <div class="d-mt" x-show="design && ! design.art" x-cloak>
                        <x-customer.look-file name="photo" :title="__('urus.photo')" :about="__('studio.photo.tall')" />
                        <button type="button" class="d-lk d-rd" x-show="has.photo" x-on:click="save({ photo_remove: 1 })">{{ __('urus.remove') }}</button>
                    </div>
                </x-customer.tool>

                <x-customer.tool id="font">
                    <div class="d-huruf">
                        @foreach (CardLook::FONTS as $key => [$family, $group, $size, $weight])
                            <button type="button" x-on:click="set('font', design?.font === '{{ $key }}' ? null : '{{ $key }}')" x-bind:aria-pressed="(look.font ?? design?.font) === '{{ $key }}' ? 'true' : 'false'" x-bind:style="design?.font === '{{ $key }}' && 'order: -1'"><span style="font:{{ $weight }} {{ round($size * .47, 2) }}rem/1.1 '{{ $family }}', 'Noto Serif SC', serif" x-text="names">{{ $event->name }}</span><small>{{ str_replace(' Variable', '', $family) }}<template x-if="design?.font === '{{ $key }}'"><i>, {{ Str::lower(__('studio.original')) }}</i></template></small></button>
                        @endforeach
                    </div>
                    <h3>{{ __('studio.size') }}</h3>
                    <x-customer.look-choice name="size" :label="__('studio.size')" :options="['small' => __('studio.size.small'), '' => __('studio.size.normal'), 'large' => __('studio.size.large')]" />
                    <div x-show="design?.art"><h3>{{ __('studio.place') }}</h3>
                    <x-customer.look-choice name="place" :label="__('studio.place')" :options="['' => __('studio.original'), 'top' => __('studio.place.top'), 'middle' => __('studio.place.middle'), 'bottom' => __('studio.place.bottom')]" /></div>
                    <h3>{{ __('studio.text') }}</h3>
                    <div class="d-huruf d-huruf-teks">
                        @foreach (CardLook::TEXTS as $key => $family)<button type="button" x-on:click="set('text', {{ $loop->first ? 'null' : "'$key'" }})" x-bind:aria-pressed="(look.text ?? '{{ array_key_first(CardLook::TEXTS) }}') === '{{ $key }}' ? 'true' : 'false'"><span style="font:400 1rem/1.3 '{{ $family }}', sans-serif">{{ str_replace(' Variable', '', $family) }}</span></button>@endforeach
                    </div>
                    <div class="d-warnas"><x-customer.look-colour name="cover" :label="__('studio.cover')" /></div>
                    <div class="d-ban d-mt" x-show="! clear" x-cloak><span>{{ __('studio.unclear') }}</span><button type="button" class="d-btn" x-on:click="mend">{{ __('studio.fix') }}</button></div>
                </x-customer.tool>

                <x-customer.tool id="back">
                    <x-customer.look-choice name="back" :label="__('studio.part.back')" :options="['' => __('studio.original'), 'photo' => __('studio.back.photo'), 'colour' => __('studio.back.colour')]" />
                    <div x-show="look.back === 'photo'" x-cloak>
                        <x-customer.look-file name="back_file" :title="__('studio.photo.own')" :about="__('studio.photo.tall')" />
                        <div x-show="has.back">
                            <label class="d-gelang"><span>{{ __('studio.back.fade') }}</span><input type="range" min="0" max="85" step="1" x-model.number="look.back_fade" x-on:input="tint('back_fade', $el.value)"></label>
                            <label class="d-gelang"><span>{{ __('studio.back.y') }}</span><input type="range" min="0" max="100" step="1" x-model.number="look.back_y" x-on:input="tint('back_y', $el.value)"></label>
                            <label class="d-gelang"><span>{{ __('studio.back.zoom') }}</span><input type="range" min="1" max="2.5" step=".05" x-model.number="look.back_zoom" x-on:input="tint('back_zoom', $el.value)"></label>
                            <button type="button" class="d-lk d-rd" x-on:click="set('back', null); save({ back_remove: 1 })">{{ __('urus.remove') }}</button>
                        </div>
                    </div>
                    <div x-show="look.back === 'colour'" x-cloak>
                        <div class="d-tona">@foreach (CardLook::BACKS as $colour)<button type="button" style="background:{{ $colour }}" x-on:click="set('back_colour', '{{ $colour }}')" x-bind:aria-pressed="look.back_colour === '{{ $colour }}' ? 'true' : 'false'" aria-label="{{ __('studio.pick.colour', ['n' => $loop->iteration]) }}"></button>@endforeach</div>
                        <div class="d-warnas"><x-customer.look-colour name="back_colour" :label="__('studio.other')" now="colours.paper" /></div>
                    </div>
                    <div class="d-ban d-mt" x-show="! clear" x-cloak><span>{{ __('studio.unclear') }}</span><button type="button" class="d-btn" x-on:click="mend">{{ __('studio.fix') }}</button></div>
                    <div class="d-mt">
                        <x-customer.look-switch name="art" x-show="look.back && ! design?.scene" :title="__('studio.art')" :about="__('studio.art.about')" />
                        <x-customer.look-switch name="whole" x-show="! scene" :title="__('studio.whole')" :about="__('studio.whole.about')" />
                        <x-customer.look-switch name="fall" x-show="scene || (design?.fall && ! design.scene)" :title="__('studio.fall')" />
                    </div>
                    <div x-show="! scene"><h3>{{ __('studio.rule') }}</h3>
                    <x-customer.look-choice name="rule" :label="__('studio.rule')" :options="['' => __('studio.rule.line'), 'ornament' => __('studio.rule.ornament'), 'none' => __('studio.rule.none')]" /></div>
                </x-customer.tool>

                <x-customer.tool id="colour">
                    <div class="d-palet">
                        <button type="button" x-on:click="paint(null)" x-bind:aria-pressed="! touched('colour') ? 'true' : 'false'"><span><i style="background:{{ $all[$event->card]['colours']['door'] ?? '#ccc' }}"></i><i style="background:{{ $all[$event->card]['colours']['button'] ?? '#999' }}"></i><i style="background:{{ $all[$event->card]['colours']['ink'] ?? '#333' }}"></i></span>{{ __('studio.original') }}</button>
                        @foreach (CardLook::PALETTES as $key => [$paper, $ink, $line, $door, $foil, $button])<button type="button" x-on:click="paint('{{ $key }}')" x-bind:aria-pressed="look.palette === '{{ $key }}' ? 'true' : 'false'"><span style="background:{{ $paper }}"><i style="background:{{ $door }}"></i><i style="background:{{ $button }}"></i><i style="background:{{ $ink }}"></i></span>{{ __("studio.palette.$key") }}</button>@endforeach
                    </div>
                    <h3>{{ __('studio.each') }}</h3>
                    <div class="d-warnas">@foreach (['paper', 'ink', 'button', 'door'] as $name)<x-customer.look-colour :$name :label="__('studio.'.$name)" />@endforeach</div>
                    <div class="d-ban d-mt" x-show="! legible" x-cloak><span>{{ __('studio.illegible') }}</span></div>
                </x-customer.tool>

                <x-customer.tool id="open">
                    <div class="d-bukaan">
                        <button type="button" x-show="original.opening === 'adegan'" x-on:click="opens('adegan')" x-bind:aria-pressed="opening === 'adegan' ? 'true' : 'false'"><span class="d-mini" aria-hidden="true"><span class="kad-screen" data-open="true"><img x-bind:src="design?.thumb" src="data:," alt=""></span></span>{{ __('studio.open.adegan') }}</button>
                        @foreach (CardLook::OPENINGS as $opening)
                            <button type="button" x-on:click="opens('{{ $opening }}')" x-bind:aria-pressed="opening === '{{ $opening }}' ? 'true' : 'false'"><span class="d-mini" data-bukaan="{{ $opening }}" aria-hidden="true"><span class="kad-screen" data-open="true"><img x-show="design?.thumb" x-bind:src="design?.thumb" src="data:," alt="">@if ($opening !== 'terus')<span class="kad-door" x-bind:class="pattern"><i></i></span><span class="kad-door kad-door-right" x-bind:class="pattern"><i></i></span>@endif</span></span>{{ __("studio.open.$opening") }}<small x-show="original.opening === '{{ $opening }}'" x-cloak>{{ __('studio.original') }}</small></button>
                        @endforeach
                    </div>
                    <p class="d-mu d-mt" x-show="opening === 'terus'" x-cloak>{{ __('studio.open.bare') }}</p>
                    <div x-show="! ['terus', 'adegan'].includes(opening)">
                        <h3>{{ __('studio.motif') }}</h3>
                        <div class="d-corak">
                            <button type="button" x-on:click="set('motif', null)" x-bind:aria-pressed="! look.motif ? 'true' : 'false'" aria-label="{{ __('studio.original') }}" title="{{ __('studio.original') }}"><i x-bind:class="`corak-${card}`" class="corak-{{ $event->card }}"></i></button>
                            @foreach ($all->where('motif', '!=', 'none')->unique('motif') as $slug => $card)<button type="button" x-show="card !== '{{ $slug }}'" x-on:click="set('motif', '{{ $slug }}')" x-bind:aria-pressed="look.motif === '{{ $slug }}' ? 'true' : 'false'" aria-label="{{ __('studio.motif.of', ['name' => $catalog->name($card)]) }}" title="{{ $catalog->name($card) }}"><i class="corak-{{ $slug }}"></i></button>@endforeach
                            <button type="button" x-on:click="set('motif', 'none')" x-bind:aria-pressed="look.motif === 'none' ? 'true' : 'false'" aria-label="{{ __('studio.motif.none') }}" title="{{ __('studio.motif.none') }}"></button>
                        </div>
                        <div class="d-warnas"><x-customer.look-colour name="door" :label="__('studio.door.colour')" /></div>
                    </div>
                </x-customer.tool>

                <x-customer.tool id="seal">
                    <div x-show="opening === 'terus'" x-cloak><p class="d-mu d-mb">{{ __('studio.seal.none') }}</p><button type="button" class="d-btn" x-on:click="opens(null)">{{ __('studio.seal.back') }}</button></div>
                    <div x-show="opening !== 'terus'">
                        <div class="d-segel" x-bind:data-warna="sealed ? 'sendiri' : null" x-bind:style="sealed && { '--e-pilih': sealed, '--e-atas': dark(sealed) ? '#fff' : '#33211b' }">
                            <button type="button" x-show="original.seal === 'adegan'" x-on:click="set('seal', null)" x-bind:aria-pressed="seal === 'adegan' ? 'true' : 'false'"><span class="kad-seal" data-tenang aria-hidden="true"><i class="kad-emb"><img x-bind:src="design?.disc" src="data:," alt=""></i></span>{{ __('studio.original') }}</button>
                            @foreach (CardLook::SEALS as $seal)<button type="button" x-on:click="set('seal', original.seal === '{{ $seal }}' ? null : '{{ $seal }}')" x-bind:aria-pressed="seal === '{{ $seal }}' ? 'true' : 'false'"><span class="kad-seal" data-tenang data-bentuk="{{ $seal }}" aria-hidden="true">@if ($seal === 'gambar')<i class="kad-emb"><img x-show="seal_photo" x-bind:src="seal_photo" src="data:," alt=""><span x-show="! seal_photo"><x-customer.icon name="cam" /></span></i>@elseif ($seal === 'tulisan')<span x-text="look.label || @js(__('kad.open', locale: $event->locale))">{{ __('kad.open', locale: $event->locale) }}</span>@else<x-kad.segel :$seal :initials="$content['initials']" id="kilat-pilih" live="look.initials || initials" />@endif</span>{{ __("studio.seal.$seal") }}</button>@endforeach
                        </div>
                        <div class="d-mt" x-show="seal === 'gambar'" x-cloak><x-customer.look-file name="seal_file" :title="__('studio.photo.own')" :about="__('studio.photo.round')" /><button type="button" class="d-lk d-rd" x-show="has.seal" x-on:click="set('seal', null); save({ seal_remove: 1 })">{{ __('urus.remove') }}</button></div>
                        <div x-show="! ['gambar', 'tulisan'].includes(seal)">
                            <h3>{{ __('studio.mark') }}</h3>
                            <div class="d-ikon">
                                <button type="button" x-on:click="set('mark', design?.mark ? 'huruf' : null)" x-bind:aria-pressed="! mark ? 'true' : 'false'"><b x-text="look.initials || initials">{{ $content['initials'] }}</b></button>
                                @foreach (CardLook::MARKS as $mark => $path)<button type="button" x-on:click="set('mark', design?.mark === '{{ $mark }}' ? null : '{{ $mark }}')" x-bind:aria-pressed="mark === '{{ $mark }}' ? 'true' : 'false'" aria-label="{{ __("studio.mark.$mark") }}"><svg class="d-ic" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg></button>@endforeach
                            </div>
                        </div>
                        <div class="d-fm d-mt">
                            <div class="d-w" x-show="! mark && ! ['gambar', 'tulisan'].includes(seal)"><x-customer.look-text name="initials" :label="__('studio.initials')" :example="$content['initials']" /></div>
                            <x-customer.look-text name="label" :label="__('studio.label')" :example="__('kad.open', locale: $event->locale)" />
                        </div>
                        <div class="d-warnas" x-show="! ['gambar', 'tulisan', 'adegan'].includes(seal)"><x-customer.look-colour name="seal_colour" :label="__('studio.seal.colour')" now="(design?.seal_colour ?? (seal === 'lilin' ? colours.button : colours.paper))" /></div>
                        <div class="d-mt"><x-customer.look-switch name="pulse" :title="__('studio.pulse')" :about="__('studio.pulse.about')" /></div>
                    </div>
                </x-customer.tool>

                <x-customer.tool id="names">
                    <div class="d-fm" x-data="{ type: @js($event->type) }">
                        <x-customer.input name="name" :label="__('order.names')" :value="$event->name" maxlength="60" required wide />
                        <label class="d-f d-w">{{ __('menu.events') }}<select name="type" x-model="type">@foreach (config('site.occasions') as $group => $of)<optgroup label="{{ __("occasions.$group") }}">@foreach (array_keys($of['items']) as $occasion)<option value="{{ $occasion }}" @selected($occasion === $event->type)>{{ __("occasions.$occasion") }}</option>@endforeach</optgroup>@endforeach @foreach (array_unique([...isset($catalog->occasions()[$event->type]) ? [] : [$event->type], 'lain']) as $other)<option value="{{ $other }}" @selected($other === $event->type)>{{ __("occasions.$other") }}</option>@endforeach</select></label>
                        <div class="d-w" x-show="type === 'lain'" @if ($event->type !== 'lain') x-cloak @endif><x-customer.input name="type_name" :label="__('gambar.type.own')" :value="$event->type_name" maxlength="40" wide :placeholder="__('gambar.type.eg')" /></div>
                        <x-customer.look-text name="kind" :label="__('studio.kind')" :example="$content['kind']" />
                        <x-customer.input name="date" type="date" :label="__('order.date')" :value="$at?->format('Y-m-d')" wide />
                        <x-customer.input name="time" type="time" :label="__('tempah.time')" :value="$at?->format('H:i')" />
                        <x-customer.input name="ends" type="time" :label="__('urus.ends')" :value="$event->ends" />
                        <label class="d-f d-w">{{ __('urus.locale') }}<select name="locale">@foreach (site_locales() + [$event->locale => config("site.locales.$event->locale")] as $code => $locale)<option value="{{ $code }}" @selected($code === $event->locale)>{{ $locale['name'] }}</option>@endforeach</select></label>
                    </div>
                    @if (class_exists(IntlCalendar::class))
                        <div class="d-mt"><label class="d-sw"><span><b>{{ __('studio.hijri') }}</b><small x-text="hijri ?? @js(__('studio.hijri.about'))">{{ $state['hijri'] ?? __('studio.hijri.about') }}</small></span><input type="checkbox" role="switch" x-bind:checked="look.hijri" x-on:change="set('hijri', $el.checked)"></label></div>
                        <div x-show="look.hijri" x-cloak><h3>{{ __('studio.hijri.shift') }}</h3><x-customer.look-choice name="hijri_shift" :label="__('studio.hijri.shift')" :options="[-1 => __('studio.hijri.less'), 0 => __('studio.original'), 1 => __('studio.hijri.more')]" /></div>
                    @endif
                </x-customer.tool>

                <x-customer.tool id="invite">
                    <x-customer.look-switch name="formal" :title="__('studio.formal')" :about="__('studio.formal.about')" />
                    <div class="d-fm d-mt" x-show="! look.formal"><x-customer.input name="hosts" :label="__('urus.hosts')" :value="$event->hosts" maxlength="120" wide :hint="__('urus.hosts.hint')" /></div>
                    <div x-show="look.formal" x-cloak>
                        <h3>{{ __('studio.verse') }}</h3>
                        <div class="d-ayat">@foreach ($verses as $verse => $text)<button type="button" x-on:click="write('{{ $verse }}')" x-bind:aria-pressed="look.invite === verses.{{ $verse }}.invite ? 'true' : 'false'">{{ __("studio.verse.$verse") }}</button>@endforeach</div>
                        <div class="d-fm d-mt">
                            <x-customer.look-text name="greeting" :label="__('studio.greeting')" />
                            <x-customer.look-text name="hosts1" :label="__('studio.hosts1')" :example="__('studio.hosts.example')" />
                            <x-customer.look-text name="hosts2" :label="__('studio.hosts2')" />
                            <x-customer.look-text name="invite" :label="__('studio.invite')" :example="$content['invite']" rows="4" />
                            <x-customer.look-text name="full1" :label="__('studio.full1')" />
                            <x-customer.look-text name="full2" :label="__('studio.full2')" />
                        </div>
                        <p class="d-hint d-mt">{{ __('studio.blank') }}</p>
                    </div>
                </x-customer.tool>

                <x-customer.tool id="programme">
                    <template x-for="(row, i) in programme" x-bind:key="row.key">
                        <div class="d-at"><input class="d-q" type="time" x-bind:name="`programme[${i}][time]`" x-model="row.time" aria-label="{{ __('tempah.time') }}"><input class="d-q" type="text" x-bind:name="`programme[${i}][what]`" x-model="row.what" maxlength="80" aria-label="{{ __('urus.programme.what') }}" placeholder="{{ __('urus.programme.what') }}"><button type="button" class="d-ib" x-on:click="programme.splice(i, 1); $nextTick(later)" aria-label="{{ __('urus.remove') }}"><x-customer.icon name="x" /></button></div>
                    </template>
                    <span class="d-err" data-ralat="programme"></span>
                    <button type="button" class="d-btn" x-show="programme.length < 20" x-on:click="addRow"><x-customer.icon name="plus" />{{ __('urus.programme.add') }}</button>
                </x-customer.tool>

                <x-customer.tool id="gallery">
                    <x-customer.look-switch name="gallery" :title="__('studio.gallery.on')" :about="__('studio.gallery.about')" />
                    <div class="d-mt" x-show="look.gallery">
                        <div x-show="gallery.length < most"><x-customer.look-file name="gallery_file" many :title="__('studio.gallery.add')" :about="__('studio.gallery.count', ['n' => count($state['gallery']), 'all' => CardLook::PHOTOS])" :live="Js::from(__('studio.gallery.count', ['all' => CardLook::PHOTOS])).'.replace(\':n\', gallery.length)'" /></div>
                        <div class="d-galeri">
                            <template x-for="(photo, i) in gallery" x-bind:key="photo.id">
                                <div><img x-bind:src="photo.url" alt="" loading="lazy"><p><button type="button" x-on:click="forward(i)" x-bind:disabled="i === 0" x-bind:aria-label="@js(__('studio.gallery.forward')).replace(':n', i + 1)"><x-customer.icon name="back" /></button><button type="button" x-on:click="save({ gallery_remove: photo.id })" x-bind:aria-label="@js(__('studio.gallery.remove')).replace(':n', i + 1)"><x-customer.icon name="x" /></button></p></div>
                            </template>
                        </div>
                        <div x-show="gallery.length > 1"><h3>{{ __('studio.gallery.layout') }}</h3>
                        <div class="d-pilih" role="group" aria-label="{{ __('studio.gallery.layout') }}"><button type="button" x-on:click="set('gallery_grid', false)" x-bind:aria-pressed="! look.gallery_grid ? 'true' : 'false'">{{ __('studio.gallery.swipe') }}</button><button type="button" x-on:click="set('gallery_grid', true)" x-bind:aria-pressed="look.gallery_grid ? 'true' : 'false'">{{ __('studio.gallery.grid') }}</button></div></div>
                    </div>
                </x-customer.tool>

                <x-customer.tool id="wishes">
                    <x-customer.look-switch name="counts" :title="__('studio.counts')" :about="__('studio.counts.about')" />
                    <h3>{{ __('kad.wishes') }}</h3>
                    @unless ($event->wishes_on)<p class="d-mu d-mb">{{ __('studio.wishes.off') }}</p>@endunless
                    <p class="d-mu">{{ __($wishes->isEmpty() ? 'studio.wishes.none' : 'studio.wishes.about') }}</p>
                    <template x-for="wish in wishes" x-bind:key="wish.id"><div class="d-ucap" x-bind:data-sorok="wish.hidden"><p><b x-text="wish.name"></b><span x-text="wish.wish"></span></p><button type="button" class="d-btn" x-on:click="hide(wish)" x-text="wish.hidden ? @js(__('studio.wishes.unhide')) : @js(__('studio.wishes.hide'))"></button></div></template>
                </x-customer.tool>

                <x-customer.tool id="song">
                    @if ($songs->isEmpty())<p class="d-mu">{{ __('urus.song.empty') }}</p>@else
                        <div class="d-li"><span class="d-play" aria-hidden="true"><x-customer.icon name="x" /></span><span><b>{{ __('urus.song.none') }}</b></span><label class="d-btn d-pick"><input type="radio" name="song_id" value="" @checked(! $event->song_id) aria-label="{{ __('urus.song.none') }}">{{ __('urus.pick') }}</label></div>
                        @foreach ($songs as $song)
                            <div class="d-li"><button type="button" class="d-play" x-on:click="listen(@js($listen($event, $song)))" x-bind:aria-pressed="heard === @js($listen($event, $song)) ? 'true' : 'false'" aria-label="{{ __('urus.song.listen', ['title' => $song->title]) }}"><x-customer.icon name="play" /></button><span><b>{{ $song->title }}</b><small>{{ implode(', ', array_filter([$song->category->names[app()->getLocale()] ?? null, $song->style, sprintf('%d:%02d', intdiv($song->seconds, 60), $song->seconds % 60)])) }}</small></span><label class="d-btn d-pick"><input type="radio" name="song_id" value="{{ $song->id }}" @checked($song->id === $event->song_id) aria-label="{{ $song->title }}">{{ __('urus.pick') }}</label></div>
                        @endforeach
                        <p class="d-mu d-mt">{{ __('urus.song.about') }}</p>
                    @endif
                    <span class="d-err" data-ralat="song_id"></span>
                </x-customer.tool>

                <x-customer.tool id="place">
                    <div class="d-fm">
                        <x-customer.input name="venue" :label="__('tempah.venue')" :value="$event->venue" maxlength="200" wide />
                        <x-customer.input name="address" :label="__('urus.address')" :value="$event->address" maxlength="300" wide />
                        <x-customer.place :$event :url="$urls['place']" />
                    </div>
                </x-customer.tool>

                <x-customer.tool id="show">
                    <x-customer.switch name="rsvp_on" :on="$event->rsvp_on" :title="__('urus.show.rsvp_on')" :about="__('urus.show.rsvp_on.about')" />
                    <label class="d-f d-mb">{{ __('studio.reply') }}<input type="date" x-bind:value="look.reply_by" x-on:change="set('reply_by', $el.value || null)"><span class="d-err" data-ralat="look.reply_by"></span><small>{{ __('studio.reply.about') }}</small></label>
                    @foreach (['wishes_on', 'map_on', 'count_on'] as $switch)<x-customer.switch :name="$switch" :on="$event->$switch" :title="__('urus.show.'.$switch)" :about="__('urus.show.'.$switch.'.about')" />@endforeach
                    <x-customer.switch name="gift_on" :on="$event->gift_on" :title="__('urus.show.gift_on')" :about="__('urus.show.gift_on.about')" x-model="gift" />
                    <div class="d-fm d-mt" x-show="gift" x-cloak>
                        <x-customer.input name="gift_bank" :label="__('urus.gift.bank')" :value="$event->gift_bank" maxlength="40" placeholder="Maybank" />
                        <x-customer.input name="gift_account" :label="__('urus.gift.account')" :value="$event->gift_account" maxlength="30" inputmode="numeric" />
                        <x-customer.input name="gift_name" :label="__('urus.gift.name')" :value="$event->gift_name" maxlength="80" wide />
                        <div class="d-w"><x-customer.look-file name="gift_qr" :title="__('urus.gift.qr')" :about="__('urus.error.image')" /><button type="button" class="d-lk d-rd" x-show="has.gift_qr" x-on:click="save({ gift_qr_remove: 1 })">{{ __('urus.remove') }}</button></div>
                    </div>
                </x-customer.tool>
                <noscript><button class="d-btn d-pri d-mt">{{ __('urus.save') }}</button></noscript>
            </div>
            <div class="d-pentas">
                <div class="d-telefon" x-ref="stage"><div><iframe x-ref="card" src="{{ $preview }}" title="{{ __('urus.preview') }}"></iframe></div></div>
                <div class="d-lihat">
                    <div class="d-pilih" role="group" aria-label="{{ __('studio.show') }}">@foreach (['closed', 'front', 'inside'] as $part)<button type="button" x-on:click="view('{{ $part }}')" x-bind:aria-pressed="show === '{{ $part }}' ? 'true' : 'false'" @if ($part === 'closed') x-bind:disabled="opening === 'terus'" @endif>{{ __("studio.show.$part") }}</button>@endforeach</div>
                    <button type="button" class="d-btn" x-on:click="play"><x-customer.icon name="play" />{{ __('studio.play') }}</button>
                </div>
            </div>
        </div>
    </form>
</x-dynamic-component>
