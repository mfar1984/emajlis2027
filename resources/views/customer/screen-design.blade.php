@php
    use App\Support\CardLook;
    use App\Support\ScreenDecor;
@endphp
<x-dynamic-component :component="$frame" :title="__('hias.title')" :event="$event" at="urus.skrin" :back="$back">
    <div class="d-studio d-reka" x-data="hiasan(@js(['decor' => $decor, 'urls' => $urls, 'token' => csrf_token(), 'most' => ScreenDecor::LOGOS, 'sizes' => ScreenDecor::SIZES, 'textSizes' => ScreenDecor::TEXT_SIZES,
        'text' => ['saving' => __('urus.saving'), 'saved' => __('hias.saved'), 'lost' => __('urus.lost'), 'full' => __('hias.full', ['n' => ScreenDecor::LOGOS]), 'unreadable' => __('studio.error.read'), 'logo' => __('hias.logo')]]))">
        <div class="d-studio-hd">
            @if ($frame === 'customer.dash')<a class="d-btn d-kecil" href="{{ $back }}" aria-label="{{ __('menu.wall') }}" title="{{ __('menu.wall') }}"><x-customer.icon name="back" /></a>@endif
            <h1 class="d-h1">{{ __('hias.title') }}</h1><span class="d-save" role="status" x-bind:data-state="state" x-text="note"></span>
        </div>
        <div class="d-studio-pg">
            <section class="d-pentas" aria-label="{{ __('hias.stage') }}">
                <div class="d-layar" x-ref="stage">
                    <div x-on:pointerdown.self="chosen = ''">
                        <iframe x-ref="frame" src="{{ $urls['preview'] }}" title="{{ __('hias.stage') }}" tabindex="-1" x-on:load="show"></iframe>
                        <div class="d-logo-semua" x-ref="field" x-on:pointerdown.self="chosen = ''">
                            <i class="d-tengah" x-show="guide.x" x-cloak></i><i class="d-tengah d-datar" x-show="guide.y" x-cloak></i>
                            <div class="d-teks" role="button" tabindex="0" data-logo="teks" aria-label="{{ __('hias.text') }}" x-show="decor.text.on && spot.width" x-cloak x-bind:aria-pressed="chosen === 'teks'" x-bind:style="{ '--l': spot.left, '--t': spot.top, '--w': spot.width, '--h': spot.height }"
                                x-on:pointerdown="drag($event, decor.text)" x-on:keydown="nudge($event, decor.text)" x-on:focus="chosen = 'teks'">
                                <span x-show="chosen === 'teks'" x-on:pointerdown.stop="drag($event, decor.text, true)"></span>
                            </div>
                            <template x-for="(logo, i) in decor.logos" x-bind:key="logo.id">
                                <div role="button" tabindex="0" x-bind:data-logo="logo.id" x-bind:class="logo.plate && 'd-alas'" x-bind:aria-label="name(i)" x-bind:aria-pressed="chosen === logo.id" x-bind:style="`left:${logo.x}%;top:${logo.y}%;width:calc(${logo.size} * var(--u));translate:-${logo.x}% -${logo.y}%`"
                                    x-on:pointerdown="drag($event, logo)" x-on:keydown="nudge($event, logo)" x-on:focus="chosen = logo.id">
                                    <img x-bind:src="address(logo.id)" alt="" draggable="false">
                                    <span x-show="chosen === logo.id" x-on:pointerdown.stop="drag($event, logo, true)"></span>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
                <p class="d-mu" x-show="decor.logos.length || decor.text.on">{{ __('hias.drag') }}</p>
            </section>
            <div class="d-panel">
                <h2 class="d-h2">{{ __('hias.text') }}</h2>
                <label class="d-sw"><span><b>{{ __('hias.text.on') }}</b><small>{{ __('hias.text.about') }}</small></span><input type="checkbox" role="switch" x-bind:checked="decor.text.on" x-on:change="write({ on: $el.checked })"></label>
                <div x-show="decor.text.on" x-cloak>
                    @foreach (['kind', 'name', 'count'] as $line)<label class="d-petak"><input type="checkbox" x-bind:checked="decor.text.{{ $line }}" x-on:change="write({ {{ $line }}: $el.checked })">{{ __("hias.text.$line") }}</label>@endforeach
                    <label class="d-gelang"><span>{{ __('hias.size') }}</span><input type="range" min="{{ ScreenDecor::TEXT_SIZES[0] }}" max="{{ ScreenDecor::TEXT_SIZES[1] }}" step="5" x-bind:value="decor.text.size" x-on:input="grow(decor.text, +$el.value)" x-on:change="keep(decor.text)"></label>
                    <button type="button" class="d-lk" x-show="decor.text.x !== null" x-on:click="write({ x: null, y: null, size: 100 })">{{ __('hias.text.reset') }}</button>
                </div>
                <h2 class="d-h2 d-mt">{{ __('hias.logos') }}</h2>
                <label class="d-naik"><input type="file" accept="image/jpeg,image/png,image/webp" multiple x-on:change="upload('logo_file', $el)"><x-customer.icon name="plus" /><span><b>{{ __('hias.add') }}</b><small x-text="sending === 'logo_file' ? @js(__('studio.photo.busy')) : @js(__('hias.add.about', ['n' => ScreenDecor::LOGOS]))"></small></span></label>
                <p class="d-err" role="alert" x-text="wrong.logo_file"></p>
                <ul class="d-logo-senarai">
                    <template x-for="(logo, i) in decor.logos" x-bind:key="logo.id">
                        <li x-bind:data-on="chosen === logo.id" x-on:pointerdown="chosen = logo.id">
                            <img x-bind:src="address(logo.id)" x-bind:alt="name(i)">
                            <div>
                                <label class="d-gelang"><span>{{ __('hias.size') }}</span><input type="range" min="{{ ScreenDecor::SIZES[0] }}" max="{{ ScreenDecor::SIZES[1] }}" step=".5" x-bind:value="logo.size" x-on:input="grow(logo, +$el.value)" x-on:change="save({ logos: [logo] })"></label>
                                <div class="d-row"><label class="d-petak"><input type="checkbox" x-bind:checked="logo.plate" x-on:change="logo.plate = $el.checked; save({ logos: [logo] })">{{ __('hias.plate') }}</label><button type="button" class="d-lk d-rd" x-on:click="drop(logo)">{{ __('hias.remove') }}</button></div>
                            </div>
                        </li>
                    </template>
                </ul>
                <h2 class="d-h2 d-mt">{{ __('hias.back') }}</h2>
                <div class="d-pilih d-mt" role="group" aria-label="{{ __('hias.back') }}">
                    @foreach (['' => 'none', 'colour' => 'colour', 'photo' => 'photo'] as $value => $key)<button type="button" x-on:click="pick(@js($value ?: null))" x-bind:aria-pressed="(asked ?? decor.back ?? '') === '{{ $value }}' ? 'true' : 'false'">{{ __("hias.back.$key") }}</button>@endforeach
                </div>
                <p class="d-mu d-mt" x-show="! (asked ?? decor.back)">{{ __('hias.back.none.about') }}</p>
                <div x-show="(asked ?? decor.back) === 'colour'" x-cloak>
                    <div class="d-tona" role="group" aria-label="{{ __('hias.back.colour') }}">@foreach (CardLook::BACKS as $colour)<button type="button" style="background:{{ $colour }}" aria-label="{{ $colour }}" x-on:click="paint('{{ $colour }}')" x-bind:aria-pressed="decor.colour === '{{ $colour }}' ? 'true' : 'false'"></button>@endforeach</div>
                    <label class="d-warna d-mt"><input type="color" x-bind:value="decor.colour" x-on:input="decor.colour = $el.value; show()" x-on:change="paint($el.value)"><span>{{ __('hias.colour') }}</span></label>
                </div>
                <div x-show="(asked ?? decor.back) === 'photo'" x-cloak>
                    <label class="d-naik"><input type="file" accept="image/jpeg,image/png,image/webp" x-on:change="upload('back_file', $el)"><x-customer.icon name="back-photo" /><span><b x-text="decor.file ? @js(__('hias.back.change')) : @js(__('hias.back.own'))"></b><small x-text="sending === 'back_file' ? @js(__('studio.photo.busy')) : @js(__('hias.back.file'))"></small></span></label>
                    <p class="d-err" role="alert" x-text="wrong.back_file"></p>
                    <label class="d-gelang d-mt" x-show="decor.file"><span>{{ __('hias.fade') }}</span><input type="range" min="0" max="{{ ScreenDecor::FADE }}" step="5" x-bind:value="decor.fade" x-on:input="decor.fade = +$el.value; show()" x-on:change="save({ fade: decor.fade })"></label>
                </div>
                @if ($event->screen_style === 'songket')<p class="d-mu d-sm d-mt" x-show="asked ?? decor.back" x-cloak>{{ __('hias.songket') }}</p>@endif
            </div>
        </div>
    </div>
</x-dynamic-component>
