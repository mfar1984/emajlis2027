{{-- Dashboard acara kamera sahaja: kod QR, gambar yang masuk dan butiran acara. --}}
@php
    $locale = app()->getLocale();
    $at = $event->localStart()?->locale($locale);
    $days = $event->daysLeft();
    $edit = $event->may('details', true);
    $album = lroute('urus.album', ['event' => $event]);
    $screen = ! $event->isOver() && $event->may('screen') && (! $event->viewer || $event->hall_display);
@endphp
<x-customer.dash :title="$event->name" :event="$event" at="urus">
    <div class="d-in">
        <div class="d-hd"><div><h1 class="d-h1">{{ $event->name }}</h1><p>{{ implode(', ', array_filter([$event->typeName(), $at?->isoFormat('dddd, LL') ?? __('majlis.no.date'), $days === null ? null : ($event->isOver() ? __('urus.over') : ($days ? trans_choice('urus.days', $days, ['n' => $days]) : __('urus.today')))])) }}</p></div></div>
        @unless ($event->active)<div class="d-ban"><span>{{ __('gambar.unpaid') }}</span>@if ($pending)<a class="d-btn d-pri" href="{{ $pending->url() }}">{{ __('majlis.pay') }}</a>@endif</div>@endunless
        <x-customer.verify />
        <x-customer.album-ends :$event><a class="d-btn d-pri" href="{{ $album }}">{{ __('album.see') }}</a></x-customer.album-ends>
        <div class="d-pair">
            <div>
                @if ($event->plan)<section class="d-box">
                    <h2 class="d-h2">{{ __('gambar.qr') }}</h2>
                    <p class="d-mu">{{ match (true) {
                        $event->cameraOpen() => __('gambar.now'),
                        ! $at => __('kamera.undated'),
                        $event->isOver() => __('gambar.closed'),
                        default => __('gambar.opens', ['date' => $at->isoFormat('D MMMM')]),
                    } }}</p>
                    <div class="d-mt"><x-customer.qr-code :$event :$qr>
                        @if ($event->may('qr-cards'))<a class="d-btn" href="{{ lroute('urus.kad-qr', ['event' => $event]) }}">{{ __('qr.print') }}</a>@endif
                        @if ($event->may('try-camera'))<a class="d-btn" href="{{ lroute('urus.cuba-kamera', ['event' => $event]) }}" target="_blank">{{ __('album.try') }}</a>@endif
                    </x-customer.qr-code></div>
                </section>@endif
            </div>
            <div>
                @if ($event->plan && $event->may('album'))<section class="d-box">
                    <div class="d-hd"><h2 class="d-h2">{{ trans_choice('skrin.photos', $count, ['n' => $count]) }}</h2><a class="d-lk" href="{{ $album }}">{{ __('album.see') }}</a></div>
                    @if ($shots->isNotEmpty())<div class="d-latest">@foreach ($shots as $shot)<a href="{{ $album }}" aria-label="{{ $shot->guest ? __('album.by', ['name' => $shot->guest]) : __('kamera.see') }}"><img src="{{ lroute('urus.album.fail', ['event' => $event, 'media' => $shot]) }}?small=1" alt="" loading="lazy"></a>@endforeach</div>@else<p class="d-mu">{{ __('gambar.empty') }}</p>@endif
                    <p class="d-mu d-sm d-mt">{{ __($event->album_view === 'private' ? 'gambar.seen.private' : 'gambar.seen.guests') }}@if ($event->may('album', true)) <a class="d-lk" href="{{ $album }}">{{ __('urus.change') }}</a>@endif</p>
                </section>@endif
                @if ($event->active && $screen)<a class="d-li d-tile d-mt" href="{{ lroute('urus.skrin', ['event' => $event]) }}"><x-customer.icon name="screen" /><span><b>{{ __('menu.wall') }}</b><small>{{ __($event->type === 'countdown' ? 'gambar.screen' : 'skrin.more') }}</small></span><x-customer.icon name="go" /></a>@endif
                @if ($edit)<form method="post" action="{{ lroute('urus.butiran', ['event' => $event]) }}" class="d-box d-mt" id="butiran" x-data="{ type: @js(old('type', $event->type)) }">
                    @csrf
                    <h2 class="d-h2">{{ __('gambar.details') }}</h2>
                    <div class="d-fm d-mt">
                        <x-customer.input name="name" :label="__('gambar.name')" :value="$event->name" maxlength="60" required wide />
                        <label class="d-f">{{ __('gambar.type') }}<select name="type" x-model="type">@foreach (array_unique([...$types, $event->type]) as $type)<option value="{{ $type }}" @selected(old('type', $event->type) === $type)>{{ __("occasions.$type") }}</option>@endforeach</select></label>
                        <div x-show="type === 'lain'" @if (old('type', $event->type) !== 'lain') x-cloak @endif><x-customer.input name="type_name" :label="__('gambar.type.own')" :value="$event->type_name" maxlength="40" x-bind:required="type === 'lain'" :placeholder="__('gambar.type.eg')" /></div>
                        <x-customer.input name="date" type="date" :label="__('gambar.date')" :value="$at?->toDateString()" required />
                        <label class="d-f">{{ __('gambar.locale') }}<select name="locale">@foreach (array_intersect_key(config('site.locales'), site_locales() + [$event->locale => 1]) as $code => $each)<option value="{{ $code }}" @selected(old('locale', $event->locale) === $code)>{{ $each['name'] }}</option>@endforeach</select></label>
                    </div>
                    <p class="d-mu d-sm d-mt">{{ __('gambar.date.hint') }}</p>
                    <button class="d-btn d-pri d-mt">{{ __('urus.save') }}</button>
                </form>@endif
            </div>
        </div>
    </div>
</x-customer.dash>
