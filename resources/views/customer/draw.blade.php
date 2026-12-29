@php($open = $event->starts_at && ! $event->screenOver())
<x-dynamic-component :component="$frame" :title="__('cabut.title')" :event="$event" at="urus.skrin" :back="$back">
    <div class="d-in" x-data="cabutan(@js($board), { url: @js($url), token: @js(csrf_token()) })">
        <div class="d-hd">
            <div class="d-row">
                @if ($frame === 'customer.dash')<a class="d-btn d-kecil" href="{{ $back }}" aria-label="{{ __('menu.wall') }}" title="{{ __('menu.wall') }}"><x-customer.icon name="back" /></a>@endif
                <h1 class="d-h1">{{ __('cabut.title') }}</h1>
            </div>
        </div>
        <div class="d-cabut">
            <section class="d-box">
                <p class="d-mu">{{ __('cabut.about') }}</p>
                @if ($open)
                    <p class="d-ban d-mt" x-show="! on" x-cloak><span>{{ __('cabut.off') }}</span></p>
                    <p class="d-bil"><b x-text="left">{{ $board['left'] }}</b> <span x-text="@js(explode('|', __('cabut.left')))[left === 1 ? 0 : 1].replace(':n', '')">{{ trim(str_replace(':n', '', trans_choice(__('cabut.left'), $board['left'] === 1 ? 1 : 2))) }}</span></p>
                    <p class="d-mu d-sm">{{ __('cabut.fair') }}</p>
                    <form x-on:submit.prevent="pick">
                        <label class="d-f d-mt">{{ __('cabut.prize') }}<input type="text" x-model="prize" maxlength="60" placeholder="{{ __('cabut.prize.hint') }}" autocomplete="off"></label>
                        <button class="d-btn d-pri d-wide d-mt d-besar" x-bind:disabled="busy || wait > 0 || ! left"><x-customer.icon name="gift" /><span x-text="wait ? @js(__('cabut.spin')) : @js(__('cabut.pick'))">{{ __('cabut.pick') }}</span></button>
                    </form>
                    <p class="d-mu d-sm d-mt" x-show="! left && ! wait" x-cloak>{{ __('cabut.none') }}</p>
                    <button type="button" class="d-btn d-wide d-mt" x-show="live" x-on:click="load({ do: 'close' })" x-bind:disabled="busy" x-cloak>{{ __('cabut.close') }}</button>
                @else
                    <p class="d-ban d-mt"><span>{{ __('cabut.closed') }}</span></p>
                @endif
                <p class="d-err" role="alert" x-show="failed" x-cloak>{{ __('album.error') }}</p>
            </section>
            <section class="d-box" aria-live="polite">
                <div class="d-hd"><h2 class="d-h2">{{ __('cabut.winners') }}</h2><button type="button" class="d-lk" x-show="winners.length && ! wait" x-on:click="reset" x-bind:class="sure && 'd-rd'" x-text="sure ? @js(__('cabut.reset.sure')) : @js(__('cabut.reset'))" x-cloak></button></div>
                <p class="d-nil" x-show="wait > 0" x-cloak>{{ __('cabut.spin') }} <b x-text="wait"></b></p>
                <p class="d-nil" x-show="! winners.length && ! wait">{{ __('cabut.empty') }}</p>
                <ol class="d-menang">
                    <template x-for="each in winners" x-bind:key="each.id">
                        <li x-bind:data-missed="each.missed">
                            <template x-if="each.src"><img x-bind:src="each.src" alt=""></template>
                            <template x-if="! each.src"><i><x-customer.icon name="gift" /></i></template>
                            <p><b x-text="each.name || @js(__('cabut.guest'))"></b><span x-text="[each.table, each.prize, each.time].filter(Boolean).join(', ')"></span></p>
                            <button type="button" class="d-btn" x-on:click="load({ do: 'missed', id: each.id, missed: ! each.missed })" x-bind:disabled="busy" x-text="each.missed ? @js(__('cabut.back')) : @js(__('cabut.missed'))"></button>
                        </li>
                    </template>
                </ol>
            </section>
        </div>
    </div>
</x-dynamic-component>
