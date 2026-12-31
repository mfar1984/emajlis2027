<x-customer.dash :title="__('menu.wall')" :event="$event" at="urus.skrin">
    <div class="d-in" x-data="papan(@js($board), { url: @js(lroute('urus.skrin.isi', ['event' => $event])), token: @js(csrf_token()) })">
        <div class="d-hd d-alb">
            <h1 class="d-h1">{{ __('menu.wall') }}</h1>
            <div class="d-row">
                <a class="d-btn" href="{{ lroute('urus.skrin.cuba', ['event' => $event]) }}" target="_blank" rel="noopener"><x-customer.icon name="eye" />{{ __('skrin.try') }}</a>
                <a class="d-btn d-tel" href="#pautan"><x-customer.icon name="share" />{{ __('skrin.link') }}</a>
                <a class="d-btn d-pri" href="{{ $url }}" target="_blank" rel="noopener"><x-customer.icon name="screen" />{{ __('skrin.open') }}</a>
            </div>
        </div>
        @unless ($event->starts_at)<p class="d-ban"><span>{{ __('skrin.undated') }}</span><a class="d-btn" href="{{ $event->camera_only ? lroute('urus', ['event' => $event]).'#butiran' : lroute('urus.kad', ['event' => $event]).'#names' }}">{{ __('urus.change') }}</a></p>@endunless
        <div class="d-live">
            <aside>
                <section class="d-box" id="pautan">
                    <div class="d-hd"><h2 class="d-h2">{{ __('skrin.link') }}</h2>@unless ($event->screenOver())<span class="d-st" x-bind:data-state="on ? 'yes' : 'none'" x-text="on ? @js(__('skrin.on')) : @js(__('skrin.off'))" role="status"></span>@endunless</div>
                    @if ($event->screenOver())
                        <p class="d-mu">{{ __('skrin.over') }}</p>
                    @else
                        <p class="d-mu">{{ __('skrin.link.about') }}</p>
                        <div class="d-link d-wrap" x-data="copy(@js($url))"><span>{{ preg_replace('#^https?://#', '', $url) }}</span><button type="button" class="d-btn" x-on:click="run"><x-customer.icon name="copy" /><span x-text="done ? @js(__('jemput.copied')) : @js(__('urus.copy'))" aria-live="polite">{{ __('urus.copy') }}</span></button></div>
                        <a class="d-btn d-wide" href="https://wa.me/?text={{ rawurlencode(__('skrin.message', ['name' => $event->name])."\n$url") }}" target="_blank" rel="noopener"><x-customer.icon name="share" />{{ __('skrin.send') }}</a>
                        @if (! $event->viewer && $event->screen_known_by)<p class="d-ban d-mt"><span>{{ __('bantu.screen', ['name' => $event->screen_known_by]) }}</span></p>@endif
                        @if ($event->may('screen/link', true))<form method="post" action="{{ lroute('urus.skrin.pautan', ['event' => $event]) }}" class="d-mt" x-data="{ sure: false }">@csrf<p class="d-mu d-sm">{{ __('skrin.link.secret') }}</p><button class="d-lk" x-on:click="if (! sure) { $event.preventDefault(); sure = true }" x-bind:class="sure && 'd-rd'" x-text="sure ? @js(__('skrin.link.sure')) : @js(__('skrin.link.change'))">{{ __('skrin.link.change') }}</button></form>@endif
                    @endif
                </section>
                <section class="d-box">
                    <h2 class="d-h2">{{ __('hias.title') }}</h2>
                    <p class="d-mu d-sm">{{ __('hias.about') }}</p>
                    <a class="d-btn d-wide d-mt" href="{{ lroute('urus.skrin.reka', ['event' => $event]) }}"><x-customer.icon name="back-photo" />{{ __('hias.open') }}</a>
                </section>
                <section class="d-box">
                    <h2 class="d-h2">{{ __('cabut.title') }}</h2>
                    <p class="d-mu d-sm">{{ __('cabut.about') }}</p>
                    <a class="d-btn d-wide d-mt" href="{{ lroute('urus.skrin.cabut', ['event' => $event]) }}"><x-customer.icon name="gift" />{{ __('cabut.open') }}</a>
                </section>
                <form method="post" action="{{ lroute('urus.skrin', ['event' => $event]) }}" class="d-box">
                    @csrf
                    <h2 class="d-h2">{{ __('skrin.style') }}</h2>
                    <p class="d-mu d-sm">{{ __('skrin.style.about') }}</p>
                    <div class="d-gaya-semua">@foreach (App\Support\HallScreen::STYLES as $style)<label class="d-opt d-gaya" title="{{ __("skrin.$style.about") }}"><input type="radio" name="screen_style" value="{{ $style }}" @checked($style === $event->screen_style) x-on:change="$el.form.submit()"><x-skrin.gaya :name="$style" /><b>{{ __("skrin.$style") }}</b></label>@endforeach</div>
                    <h2 class="d-h2 d-mt">{{ __('skrin.settings') }}</h2>
                    <x-customer.switch name="screen_review" :on="$event->screen_review" :title="__('skrin.review')" :about="__('skrin.review.about')" x-on:change="$el.form.submit()" />
                    @if ($event->camera_only)
                    <x-customer.switch name="screen_wishes" :on="$event->screen_wishes" :title="__('skrin.wishes')" :about="__('skrin.wishes.camera')" x-on:change="$el.form.submit()" />
                    @else
                    <x-customer.switch name="screen_wishes" :on="$event->screen_wishes && $event->wishes_on" :title="__('skrin.wishes')" :about="$event->wishes_on ? __('skrin.wishes.about') : __('skrin.wishes.card')" :disabled="! $event->wishes_on" x-on:change="$el.form.submit()" />
                    @unless ($event->wishes_on)<input type="hidden" name="screen_wishes" value="{{ (int) $event->screen_wishes }}">@endunless
                    @endif
                    <noscript><button class="d-btn d-pri">{{ __('urus.save') }}</button></noscript>
                </form>
            </aside>
            <section>
                <div class="d-chips" role="group" aria-label="{{ __('menu.wall') }}">
                    @foreach (App\Support\HallScreen::STATES as $state)<button type="button" x-bind:aria-pressed="tab === '{{ $state }}'" x-on:click="tab = '{{ $state }}'; sure = null">{{ __("skrin.tab.$state") }} <span x-text="counts.{{ $state }}">{{ $board['counts'][$state] }}</span></button>@endforeach
                </div>
                <p class="d-err" role="alert" x-show="failed" x-cloak>{{ __('album.error') }}</p>
                <p class="d-mu d-sm d-off" x-show="tab === 'off' && items.off.some((item) => item.kind === 'photo')" x-cloak>{{ __('skrin.off.about') }}</p>
                <div class="d-items" x-show="items[tab].length">
                    <template x-for="item in items[tab]" x-bind:key="item.key">
                        <article x-bind:aria-busy="busy === item.key">
                            <template x-if="item.kind === 'photo'"><img x-bind:src="item.src" alt="" loading="lazy"></template>
                            <template x-if="item.kind === 'wish'"><blockquote x-text="item.text"></blockquote></template>
                            <template x-if="item.kind === 'photo' && item.text"><p x-text="item.text"></p></template>
                            <p><b x-text="item.name"></b> <span x-text="item.table"></span></p>
                            <div>
                                <button type="button" class="d-btn" x-show="tab !== 'showing' && sure !== item.key" x-bind:class="tab === 'waiting' && 'd-pri'" x-on:click="mark(item, true)"><x-customer.icon name="tick" />{{ __('album.show') }}</button>
                                <button type="button" class="d-btn" x-show="tab !== 'off'" x-on:click="mark(item, false)"><x-customer.icon name="x" />{{ __('skrin.remove') }}</button>
                                <button type="button" class="d-btn" x-show="tab === 'off' && item.kind === 'photo'" x-bind:class="sure === item.key && 'd-rd'" x-on:click="remove(item)" x-text="sure === item.key ? @js(__('album.sure')) : @js(__('album.delete'))">{{ __('album.delete') }}</button>
                                <button type="button" class="d-btn d-batal" x-show="sure === item.key" x-on:click="sure = null" aria-label="{{ __('skrin.cancel') }}"><x-customer.icon name="x" /></button>
                            </div>
                        </article>
                    </template>
                </div>
                @foreach (App\Support\HallScreen::STATES as $state)<p class="d-nil" x-show="tab === '{{ $state }}' && ! items.{{ $state }}.length" x-cloak>{{ __("skrin.empty.$state") }}</p>@endforeach
                <button type="button" class="d-btn d-mt" x-show="counts[tab] > items[tab].length && rows < 1200" x-on:click="more" x-cloak>{{ __('skrin.older') }}</button>
            </section>
        </div>
    </div>
</x-customer.dash>
