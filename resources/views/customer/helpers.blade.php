@use('App\Models\EventHelper')
@php
    $locale = app()->getLocale();
    $when = fn ($date) => $date->setTimezone(config('admin.timezone'))->locale($locale)->isoFormat('LL');
    $owner = auth('customer')->user();
@endphp
<x-customer.dash :title="__('bantu.title')" :event="$event" at="urus.bersama">
    <div class="d-in">
        <a class="d-back" href="{{ lroute('urus.lagi', ['event' => $event]) }}"><x-customer.icon name="back" />{{ __('urus.tab.urus.lagi') }}</a>
        <div class="d-hd"><div><h1 class="d-h1">{{ __('bantu.title') }}</h1><p>{{ __('bantu.about') }}</p></div></div>
        @if ($event->screen_known_by && ! $event->screenOver())<p class="d-ban"><span>{{ __('bantu.screen', ['name' => $event->screen_known_by]) }}</span><a class="d-btn" href="{{ lroute('urus.skrin', ['event' => $event]) }}#pautan">{{ __('skrin.link.change') }}</a></p>@endif
        <div class="d-team">
            <section class="d-box">
                <h2 class="d-h2">{{ __('bantu.people') }}</h2>
                <div class="d-li"><span class="d-av">{{ Str::upper(Str::substr($owner->name, 0, 1)) }}</span><span><b>{{ $owner->name }}</b><small>{{ __('bantu.owner') }}</small></span></div>
                @foreach ($helpers as $helper)
                    <article class="d-helper">
                        <span class="d-av">{{ Str::upper(Str::substr($helper->name, 0, 1)) }}</span>
                        <div>
                            <b>{{ $helper->name }}</b>
                            <small>{{ $helper->joined_at ? $helper->customer->email : __($helper->expired() ? 'bantu.expired' : 'bantu.waiting', ['date' => $helper->expires_at ? $when($helper->expires_at) : '']) }}</small>
                        </div>
                        <form method="post" action="{{ lroute('urus.bersama.satu', ['event' => $event, 'helper' => $helper]) }}" class="d-f">
                            @csrf @method('PUT')
                            <select name="role" aria-label="{{ __('bantu.role.of', ['name' => $helper->name]) }}" onchange="this.form.submit()">@foreach (EventHelper::roles($event) as $role)<option value="{{ $role }}" @selected($role === $helper->role)>{{ __("bantu.role.$role") }}</option>@endforeach</select>
                            <noscript><button class="d-btn">{{ __('urus.save') }}</button></noscript>
                        </form>
                        <form method="post" action="{{ lroute('urus.bersama.satu', ['event' => $event, 'helper' => $helper]) }}" x-data="{ sure: false }">
                            @csrf @method('DELETE')
                            <button class="d-lk d-rd" x-on:click="if (! sure) { $event.preventDefault(); sure = true }" x-text="sure ? @js(__('urus.guest.sure')) : @js(__('urus.remove'))" aria-label="{{ __('urus.remove') }} {{ $helper->name }}">{{ __('urus.remove') }}</button>
                        </form>
                        @if ($helper->expired())
                            <form method="post" action="{{ lroute('urus.bersama.pautan', ['event' => $event, 'helper' => $helper]) }}" class="d-invite">@csrf<button class="d-btn">{{ __('bantu.renew') }}</button></form>
                        @elseif (! $helper->joined_at)
                            <div class="d-invite">
                                <a class="d-btn d-pri" href="https://wa.me/?text={{ rawurlencode(__('bantu.message', ['name' => $helper->name, 'event' => $event->name])."\n".$helper->url()) }}" target="_blank" rel="noopener"><x-customer.icon name="share" />{{ __('urus.share.whatsapp') }}</a>
                                <button type="button" class="d-btn" x-data="copy(@js($helper->url()))" x-on:click="run"><x-customer.icon name="copy" /><span x-text="done ? @js(__('jemput.copied')) : @js(__('urus.guest.link'))" aria-live="polite">{{ __('urus.guest.link') }}</span></button>
                            </div>
                        @endif
                    </article>
                @endforeach
            </section>
            <form method="post" action="{{ lroute('urus.bersama', ['event' => $event]) }}" class="d-box">
                @csrf
                <h2 class="d-h2">{{ __('bantu.invite') }}</h2>
                <p class="d-mu">{{ __('bantu.invite.about', ['n' => EventHelper::DAYS]) }}</p>
                <div class="d-fm d-mt">
                    <x-customer.input name="name" :label="__('urus.guest.name')" maxlength="80" required wide />
                    @if ($mail)<x-customer.input name="email" type="email" :label="__('akaun.email')" :hint="__('bantu.email.hint')" maxlength="255" wide />@endif
                </div>
                <fieldset class="d-mt">
                    <legend class="d-f">{{ __('bantu.role') }}</legend>
                    @foreach (EventHelper::roles($event) as $role)<label class="d-opt"><input type="radio" name="role" value="{{ $role }}" @checked(old('role', 'all') === $role)><span><b>{{ __("bantu.role.$role") }}</b><small>{{ __($event->camera_only ? "gambar.role.$role" : "bantu.role.$role.about") }}</small></span></label>@endforeach
                    <span class="d-err">{{ $errors->first('role') }}</span>
                </fieldset>
                <button class="d-btn d-pri d-wide d-mt">{{ __('bantu.invite.go') }}</button>
                <p class="d-mu d-sm d-mt">{{ __('bantu.never') }}</p>
            </form>
            <section class="d-box">
                <h2 class="d-h2">{{ __('bantu.activity') }}</h2>
                @forelse ($activities as $activity)
                    <div class="d-li"><span class="d-av">{{ Str::upper(Str::substr($activity->actor, 0, 1)) }}</span><span><b>{{ __("bantu.did.$activity->what", ['who' => $activity->actor, 'name' => $activity->subject]) }}</b><small>{{ $activity->updated_at->locale($locale)->diffForHumans() }}</small></span></div>
                @empty
                    <p class="d-mu d-mt">{{ __('bantu.activity.none') }}</p>
                @endforelse
            </section>
        </div>
    </div>
</x-customer.dash>
