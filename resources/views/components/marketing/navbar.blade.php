@php($home = lroute('home'))
{{-- Laman hadapan tiada sesi, jadi hanya halaman pelanggan tahu siapa yang sudah masuk. --}}
@php($door = request()->hasSession() && auth('customer')->check() ? ['majlis', 'majlis.title'] : ['log-masuk', 'nav.login'])
@php($stages = config('site.menu_features'))
@inject('catalog', 'App\Support\CardCatalog')
@php($shop = lroute('kad-digital'))
@php($picks = $catalog->only(config('site.card_picks')))
@php($go = '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>')
<style>{!! $catalog->css($picks) !!}</style>
<header x-data="navbar" data-solid="false" x-bind:data-solid="solid || open ? 'true' : 'false'" x-on:keydown.escape="escape" x-on:click.outside="shut" x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) shut()" class="nav">
    <div class="wrap nav-bar">
        <a href="{{ $home }}" class="flex justify-self-start"><x-marketing.logo /></a>
        <nav class="nav-links" aria-label="{{ __('nav.menu') }}">
            <div class="nav-drop" x-on:pointerenter="hover($event, 'cards')" x-on:pointerleave="leave($event)">
                <button type="button" data-menu="cards" x-on:click="toggle('cards')" aria-expanded="false" x-bind:aria-expanded="panel === 'cards' ? 'true' : 'false'" aria-controls="menu-kad" x-bind:data-on="here === 'kad' ? 'true' : 'false'">{{ __('nav.card') }}<x-marketing.arrow /></button>
                <div id="menu-kad" class="nav-panel nav-mega" x-show="panel === 'cards'" x-cloak x-transition.opacity.duration.200ms x-on:click="shut">
                    <div class="nav-cards">
                        <div class="nav-themes">
                            <h2>{{ __('menu.themes') }}</h2>
                            @foreach ($catalog->themes() as $key => $theme)<a href="{{ $shop }}?theme={{ $key }}">{{ $theme }}</a>@endforeach
                        </div>
                        <div>
                            <h2>{{ __('menu.picks') }}</h2>
                            <div class="nav-picks">@foreach ($picks as $card)<x-marketing.nav-pick :card="$card" />@endforeach</div>
                        </div>
                    </div>
                    <p><a href="{{ $shop }}">{{ __('shop.all', ['count' => $catalog->all()->count()]) }}{!! $go !!}</a><span class="ml-auto">{{ __('menu.free') }}</span></p>
                </div>
            </div>

            <div class="nav-drop" x-on:pointerenter="hover($event, 'features')" x-on:pointerleave="leave($event)">
                <button type="button" data-menu="features" x-on:click="toggle('features')" aria-expanded="false" x-bind:aria-expanded="panel === 'features' ? 'true' : 'false'" aria-controls="menu-ciri" x-bind:data-on="here === 'ciri' ? 'true' : 'false'">{{ __('menu.features') }}<x-marketing.arrow /></button>
                <div id="menu-ciri" class="nav-panel nav-mega" x-show="panel === 'features'" x-cloak x-transition.opacity.duration.200ms x-on:click="shut">
                    <div class="nav-stages">
                        @foreach ($stages as $stage => $group)
                            <div>
                                <img src="{{ asset("images/kecil-{$group['image']}.webp") }}" alt="" loading="lazy">
                                <h2>{{ __("menu.$stage") }}</h2>
                                @foreach ($group['items'] as $item => [$anchor, $icon])
                                    <a href="{{ $home }}#{{ $anchor }}"><i><svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg></i>{{ __("menu.$item") }}</a>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    <p>{{ __('menu.new', ['name' => config('site.name')]) }} <a href="{{ $home }}#how">{{ __('menu.how') }}<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg></a></p>
                </div>
            </div>

            <div class="nav-drop" x-on:pointerenter="hover($event, 'events')" x-on:pointerleave="leave($event)">
                <button type="button" data-menu="events" x-on:click="toggle('events')" aria-expanded="false" x-bind:aria-expanded="panel === 'events' ? 'true' : 'false'" aria-controls="menu-majlis">{{ __('menu.events') }}<x-marketing.arrow /></button>
                <div id="menu-majlis" class="nav-panel nav-mega nav-wide" x-show="panel === 'events'" x-cloak x-transition.opacity.duration.200ms x-on:click="shut">
                    <div class="nav-events">
                        @foreach (config('site.occasions') as $group => $of)
                            <div>
                                <div class="arch"><img src="{{ asset("images/kecil-{$of['image']}.webp") }}" alt="" loading="lazy" style="object-position:{{ $of['focus'] }}"></div>
                                <h2>{{ __("occasions.$group") }}</h2>
                                @foreach (array_keys($of['items']) as $occasion)<a href="{{ $shop }}?event={{ $occasion }}">{{ __("occasions.$occasion") }}</a>@endforeach
                            </div>
                        @endforeach
                        @if (config('site.plans.camera.on'))<div>
                            <div class="arch"><img src="{{ asset('images/kecil-dewan-malam.webp') }}" alt="" loading="lazy"></div>
                            <h2>{{ plan_name('camera') }}</h2>
                            @foreach (array_keys(config('site.camera_occasions')) as $occasion)<a href="{{ lroute('tempah.kamera') }}?type={{ $occasion }}">{{ __("occasions.$occasion") }}</a>@endforeach
                        </div>@endif
                    </div>
                </div>
            </div>

            <a href="{{ $home }}#pricing" x-bind:data-on="here === 'pricing' ? 'true' : 'false'">{{ __('nav.pricing') }}</a>
            @if (config('site.plans.camera.on'))<a href="{{ lroute('tempah.kamera') }}" class="max-xl:hidden">{{ plan_name('camera') }}</a>@endif
        </nav>
        <div class="col-start-3 flex items-center gap-1 justify-self-end lg:gap-2">
            <x-marketing.languages />
            <a href="{{ lroute($door[0]) }}" class="link px-3 py-2 t-small font-semibold whitespace-nowrap max-lg:hidden">{{ __($door[1]) }}</a>
            <a href="{{ lroute('tempah') }}" class="btn btn-primary nav-create">{{ __('nav.create') }}</a>
            <button type="button" data-menu="phone" class="-mr-2 grid size-11 place-items-center lg:hidden" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="menu" aria-label="{{ __('nav.menu') }}">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path x-show="! open" d="M3 8h18M3 16h18"/><path x-show="open" x-cloak d="M5 5l14 14M19 5L5 19"/></svg>
            </button>
        </div>
    </div>

    <div id="menu" x-show="open" x-cloak x-collapse class="nav-menu nav-phone lg:hidden">
        <nav class="wrap" aria-label="{{ __('nav.menu') }}" x-on:click="if ($event.target.closest('a')) shut()">
            <button type="button" x-on:click="toggle('cards')" x-bind:aria-expanded="panel === 'cards' ? 'true' : 'false'" aria-controls="telefon-kad">{{ __('nav.card') }}<x-marketing.arrow /></button>
            <div id="telefon-kad" x-show="panel === 'cards'" x-cloak x-collapse>
                <div class="nav-cards">
                    <div class="nav-picks">@foreach ($picks as $card)<x-marketing.nav-pick :card="$card" />@endforeach</div>
                    <div class="nav-themes">
                        <h2>{{ __('menu.themes') }}</h2>
                        @foreach ($catalog->themes() as $key => $theme)<a href="{{ $shop }}?theme={{ $key }}">{{ $theme }}</a>@endforeach
                    </div>
                    <a href="{{ $shop }}" class="btn btn-secondary">{{ __('shop.all', ['count' => $catalog->all()->count()]) }}</a>
                </div>
            </div>
            <button type="button" x-on:click="toggle('features')" x-bind:aria-expanded="panel === 'features' ? 'true' : 'false'" aria-controls="telefon-ciri">{{ __('menu.features') }}<x-marketing.arrow /></button>
            <div id="telefon-ciri" x-show="panel === 'features'" x-cloak x-collapse>
                <div class="nav-stages">
                    @foreach ($stages as $stage => $group)
                        <div>
                            <h2>{{ __("menu.$stage") }}</h2>
                            @foreach ($group['items'] as $item => [$anchor, $icon])
                                <a href="{{ $home }}#{{ $anchor }}"><i><svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg></i>{{ __("menu.$item") }}</a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            <button type="button" x-on:click="toggle('events')" x-bind:aria-expanded="panel === 'events' ? 'true' : 'false'" aria-controls="telefon-majlis">{{ __('menu.events') }}<x-marketing.arrow /></button>
            <div id="telefon-majlis" x-show="panel === 'events'" x-cloak x-collapse>
                <div class="nav-events">
                    @foreach (config('site.occasions') as $group => $of)
                        <div>
                            <div class="arch"><img src="{{ asset("images/kecil-{$of['image']}.webp") }}" alt="" loading="lazy" style="object-position:{{ $of['focus'] }}"></div>
                            <h2>{{ __("occasions.$group") }}</h2>
                            @foreach (array_keys($of['items']) as $occasion)<a href="{{ $shop }}?event={{ $occasion }}">{{ __("occasions.$occasion") }}</a>@endforeach
                        </div>
                    @endforeach
                    @if (config('site.plans.camera.on'))<div>
                        <div class="arch"><img src="{{ asset('images/kecil-dewan-malam.webp') }}" alt="" loading="lazy"></div>
                        <h2>{{ plan_name('camera') }}</h2>
                        @foreach (array_keys(config('site.camera_occasions')) as $occasion)<a href="{{ lroute('tempah.kamera') }}?type={{ $occasion }}">{{ __("occasions.$occasion") }}</a>@endforeach
                    </div>@endif
                </div>
            </div>
            <a href="{{ $home }}#pricing">{{ __('nav.pricing') }}</a>
            @if (config('site.plans.camera.on'))<a href="{{ lroute('tempah.kamera') }}">{{ plan_name('camera') }}</a>@endif
            <a href="{{ $home }}#how">{{ __('nav.how') }}</a>
            <a href="{{ lroute($door[0]) }}" class="nav-login">{{ __($door[1]) }}</a>
            <a href="{{ lroute('tempah') }}" class="btn btn-primary">{{ __('nav.create') }}</a>
        </nav>
    </div>
</header>
