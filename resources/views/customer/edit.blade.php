@inject('catalog', 'App\Support\CardCatalog')
@php
    $at = $event->localStart();
    $locked = $cards->reject($fits);
    // Pilihan pertama bagi majlis aktif tanpa kamera terus dikunci.
    $once = $event->active && ! $event->plan && ! $fixed;
    $preview = lroute('urus.pratonton', ['event' => $event]);
@endphp
<x-customer.dash :title="__('urus.tab.urus.kad')" :event="$event" at="urus.kad">
    <x-slot:head><style>{!! $catalog->css($cards) !!}</style></x-slot:head>
    <div class="d-in" x-data="sunting(@js(['programme' => $event->programme ?? [], 'gift' => $event->gift_on, 'photo' => $event->photo !== null, 'gift_qr' => $event->gift_qr !== null, 'card' => $event->card, 'fixed' => $fixed, 'saving' => __('urus.saving'), 'saved' => __('urus.saved'), 'wrong' => __('urus.wrong'), 'lost' => __('urus.lost')]))" x-bind:data-design="card" data-design="{{ $event->card }}">
        <div class="d-hd"><div><h1 class="d-h1">{{ __('urus.tab.urus.kad') }}</h1><p>{{ __('urus.edit.about') }}</p></div><span class="d-save" role="status" x-bind:data-state="state" x-text="note"></span></div>
        <div class="d-ed">
            <form method="post" action="{{ lroute('urus.kad', ['event' => $event]) }}" enctype="multipart/form-data" x-ref="form" x-on:input="later" x-on:change="later" x-on:submit.prevent="save">
                @csrf
                <x-customer.section id="design" icon="card" :$summary>
                    @if ($once)<p class="d-mu d-mb">{{ __('urus.cards.once') }}</p>@endif
                    <div class="d-cards">
                        @foreach ($cards as $card)
                            <label>
                                @unless ($fixed)<input type="radio" name="card" value="{{ $card['slug'] }}" x-model="card" @checked($card['slug'] === $event->card) @if ($fits($card)) x-bind:disabled="fixed" @else disabled @endif @if ($once) x-on:click="confirm(@js(__('urus.cards.confirm'))) || $event.preventDefault()" @endif>@endunless
                                <x-marketing.kad-thumb :card="$card" :samples="collect([[...$catalog->personal($card, ['type' => $event->type, 'name' => $event->name, 'date' => $at?->toDateString(), 'venue' => $event->venue]), 'photo' => null]])" />
                                <b>{{ $catalog->name($card) }}</b>@unless ($fixed)<small>{{ $event->plan ? __('receipt.free') : "RM{$card['price']}" }}</small>@endunless
                            </label>
                        @endforeach
                    </div>
                    <p class="d-mu d-mt" x-show="fixed" @unless ($fixed) x-cloak @endunless>{{ __('urus.cards.fixed') }} @if ($event->active && ! $event->viewer)<a class="d-lk" href="{{ lroute('urus.kamera', ['event' => $event]) }}">{{ __('urus.camera.add') }}</a>@endif</p>
                    <span class="d-err" data-ralat="card"></span>
                    @if ($locked->isNotEmpty())<p class="d-mu d-mt">{{ __('urus.cards.locked') }} @if ($event->active && ! $event->viewer)<a class="d-lk" href="{{ lroute('urus.kamera', ['event' => $event]) }}">{{ __('urus.camera.add') }}</a>@endif</p>@endif
                    <div class="d-upload d-mt" x-show="@js($cards->filter(fn ($card) => ! $card['art'])->keys()).includes(card)" x-cloak>
                        <label class="d-btn"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" x-on:change.stop="shrink"><x-customer.icon name="cam" />{{ __('urus.photo') }}</label>
                        <button type="button" class="d-lk d-rd" x-show="has.photo" x-on:click="drop('photo')">{{ __('urus.remove') }}</button>
                    </div>
                    <span class="d-err" data-ralat="photo"></span>
                </x-customer.section>
                <x-customer.section id="names" icon="users" :$summary>
                    <div class="d-fm">
                        <x-customer.input name="name" :label="__('order.names')" :value="$event->name" maxlength="60" required wide />
                        <label class="d-f">{{ __('menu.events') }}<select name="type">@foreach (config('site.occasions') as $group => $of)<optgroup label="{{ __("occasions.$group") }}">@foreach (array_keys($of['items']) as $occasion)<option value="{{ $occasion }}" @selected($occasion === $event->type)>{{ __("occasions.$occasion") }}</option>@endforeach</optgroup>@endforeach</select></label>
                        <label class="d-f">{{ __('urus.locale') }}<select name="locale">@foreach (site_locales() + [$event->locale => config("site.locales.$event->locale")] as $code => $locale)<option value="{{ $code }}" @selected($code === $event->locale)>{{ $locale['name'] }}</option>@endforeach</select></label>
                        <x-customer.input name="hosts" :label="__('urus.hosts')" :value="$event->hosts" maxlength="120" wide :hint="__('urus.hosts.hint')" />
                    </div>
                </x-customer.section>
                <x-customer.section id="when" icon="cal" :$summary>
                    <div class="d-fm">
                        <x-customer.input name="date" type="date" :label="__('order.date')" :value="$at?->format('Y-m-d')" wide />
                        <x-customer.input name="time" type="time" :label="__('tempah.time')" :value="$at?->format('H:i')" />
                        <x-customer.input name="ends" type="time" :label="__('urus.ends')" :value="$event->ends" />
                        <x-customer.input name="venue" :label="__('tempah.venue')" :value="$event->venue" maxlength="200" wide />
                        <x-customer.input name="address" :label="__('urus.address')" :value="$event->address" maxlength="300" wide  />
                        <x-customer.place :$event />
                    </div>
                </x-customer.section>
                <x-customer.section id="programme" icon="help" :$summary>
                    <template x-for="(row, i) in programme" x-bind:key="row.key">
                        <div class="d-at"><input class="d-q" type="time" x-bind:name="`programme[${i}][time]`" x-model="row.time" aria-label="{{ __('tempah.time') }}"><input class="d-q" type="text" x-bind:name="`programme[${i}][what]`" x-model="row.what" maxlength="80" aria-label="{{ __('urus.programme.what') }}" placeholder="{{ __('urus.programme.what') }}"><button type="button" class="d-ib" x-on:click="programme.splice(i, 1); later()" aria-label="{{ __('urus.remove') }}"><x-customer.icon name="x" /></button></div>
                    </template>
                    <span class="d-err" data-ralat="programme"></span>
                    <button type="button" class="d-btn" x-show="programme.length < 20" x-on:click="addRow"><x-customer.icon name="plus" />{{ __('urus.programme.add') }}</button>
                </x-customer.section>
                <x-customer.section id="song" icon="play" :$summary>
                    @if ($songs->isEmpty())<p class="d-mu">{{ __('urus.song.empty') }}</p>@else
                        <div class="d-li"><span class="d-play" aria-hidden="true"><x-customer.icon name="x" /></span><span><b>{{ __('urus.song.none') }}</b></span><label class="d-btn d-pick"><input type="radio" name="song_id" value="" @checked(! $event->song_id) aria-label="{{ __('urus.song.none') }}">{{ __('urus.pick') }}</label></div>
                        @foreach ($songs as $song)
                            <div class="d-li"><button type="button" class="d-play" x-on:click="listen(@js(lroute('lagu', ['song' => $song])))" x-bind:aria-pressed="heard === @js(lroute('lagu', ['song' => $song])) ? 'true' : 'false'" aria-label="{{ __('urus.song.listen', ['title' => $song->title]) }}"><x-customer.icon name="play" /></button><span><b>{{ $song->title }}</b><small>{{ implode(', ', array_filter([$song->category->names[app()->getLocale()] ?? null, $song->style, sprintf('%d:%02d', intdiv($song->seconds, 60), $song->seconds % 60)])) }}</small></span><label class="d-btn d-pick"><input type="radio" name="song_id" value="{{ $song->id }}" @checked($song->id === $event->song_id) aria-label="{{ $song->title }}">{{ __('urus.pick') }}</label></div>
                        @endforeach
                        <p class="d-mu d-mt">{{ __('urus.song.about') }}</p>
                    @endif
                    <span class="d-err" data-ralat="song_id"></span>
                </x-customer.section>
                <x-customer.section id="show" icon="eye" :$summary>
                    @foreach (['rsvp_on', 'wishes_on', 'map_on', 'count_on'] as $switch)<x-customer.switch :name="$switch" :on="$event->$switch" :title="__('urus.show.'.$switch)" :about="__('urus.show.'.$switch.'.about')" />@endforeach
                    <x-customer.switch name="gift_on" :on="$event->gift_on" :title="__('urus.show.gift_on')" :about="__('urus.show.gift_on.about')" x-model="gift" />
                    <div class="d-fm d-mt" x-show="gift" x-cloak>
                        <x-customer.input name="gift_bank" :label="__('urus.gift.bank')" :value="$event->gift_bank" maxlength="40" placeholder="Maybank" />
                        <x-customer.input name="gift_account" :label="__('urus.gift.account')" :value="$event->gift_account" maxlength="30" inputmode="numeric" />
                        <x-customer.input name="gift_name" :label="__('urus.gift.name')" :value="$event->gift_name" maxlength="80" wide />
                        <div class="d-w"><div class="d-upload"><label class="d-btn"><input type="file" name="gift_qr" accept="image/jpeg,image/png,image/webp"><x-customer.icon name="plus" />{{ __('urus.gift.qr') }}</label><button type="button" class="d-lk d-rd" x-show="has.gift_qr" x-on:click="drop('gift_qr')">{{ __('urus.remove') }}</button></div><span class="d-err" data-ralat="gift_qr"></span></div>
                    </div>
                </x-customer.section>
                <noscript><button class="d-btn d-pri d-mt">{{ __('urus.save') }}</button></noscript>
                <a class="d-btn d-pri d-fab" href="{{ $preview }}" target="_blank" rel="noopener"><x-customer.icon name="eye" />{{ __('urus.view') }}</a>
            </form>
            <aside class="d-ph" aria-label="{{ __('urus.preview') }}"><div><iframe x-ref="card" src="{{ $preview }}" title="{{ __('urus.preview') }}" loading="lazy"></iframe></div><p class="d-mu">{{ __('urus.preview.about') }}</p></aside>
        </div>
    </div>
</x-customer.dash>
