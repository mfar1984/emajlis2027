@props(['event', 'rsvp', 'problems', 'input', 'answered', 'preview', 'tables', 'over', 'by' => null])
@php
    $max = $rsvp?->max ?? $event->open_max;
    $replied = $rsvp && $rsvp->reply !== 'wait';
    $wrong = $problems->isNotEmpty();
    $reply = $wrong && in_array($input['reply'], ['yes', 'no'], true) ? $input['reply'] : ($replied && $rsvp->reply !== 'maybe' ? $rsvp->reply : '');
    // Sebelum menjawab, semua nama yang diisi oleh tuan rumah sudah ditanda hadir.
    $people = $wrong ? $input['people'] : array_map(fn ($person) => [...$person, 'coming' => $replied ? $person['coming'] : true], $rsvp?->everyone() ?? []);
    $people = $people ?: [['name' => '', 'coming' => true]];
@endphp
<section {{ $attributes }} data-part="rsvp" id="rsvp" x-data="keluarga(@js($people), {{ $max }}, '{{ $reply }}', {{ $replied && ! $wrong ? 'true' : 'false' }})">
    <h2>RSVP</h2>
    @if ($over)
        <p>{{ __('jemput.closed') }}</p>
    @else
        @if ($replied && ! $wrong)
            <div class="kad-jawab" x-show="done">
                @if ($answered)<p role="status">{{ __($rsvp->reply === 'no' ? 'jemput.thanks.no' : 'jemput.thanks') }}</p>@endif
                <b class="kad-name">{{ $rsvp->reply === 'no' ? __('kad.no') : __('jemput.coming', ['n' => $rsvp->pax]) }}</b>
                @if ($rsvp->reply !== 'no')<p>{{ implode(', ', array_column(array_filter($rsvp->everyone(), fn ($person) => $person['coming']), 'name')) }}</p>@endif
                @if ($tables)<p class="kad-meja">{{ __('jemput.table') }}@foreach ($tables as $table => $names)<b>{{ $table }}</b>@if (count($tables) > 1){{ implode(', ', $names) }}@endif @endforeach</p>@endif
                <button type="button" class="kad-choice kad-lebar" x-on:click="done = false">{{ __('jemput.change') }}</button>
            </div>
        @endif
        <form method="post" action="{{ $rsvp ? $rsvp->url() : $event->url() }}#rsvp" x-show="! done" @if ($replied && ! $wrong) x-cloak @endif @if ($preview) x-on:submit.prevent="" @endif>
            <p>{{ $by ? __('jemput.reply.by', ['date' => $by]) : __('kad.ask') }}</p>
            <input type="hidden" name="kunci" value="{{ $input['kunci'] ?? ($preview ? '' : Str::random(20)) }}">
            <input type="text" name="laman" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute -left-[999rem]">
            <div class="kad-row">
                @foreach (['yes', 'no'] as $answer)<label class="kad-choice kad-pilih"><input type="radio" name="reply" value="{{ $answer }}" x-model="reply" @checked($reply === $answer) required>{{ __("kad.$answer") }}</label>@endforeach
            </div>
            @if ($wrong)<p class="kad-silap" role="alert">{{ $problems->first() }}</p>@endif
            <div class="kad-borang" x-show="reply" x-cloak>
                <fieldset>
                    <legend x-text="reply === 'yes' ? @js(__('jemput.who')) : @js(__('jemput.your.name'))">{{ __('jemput.who') }}</legend>
                    <template x-for="(person, i) in people" x-bind:key="person.key">
                        <div class="kad-orang" x-show="i === 0 || reply === 'yes'">
                            <input type="hidden" x-bind:name="`people[${i}][coming]`" x-bind:value="person.coming ? 1 : 0">
                            <button type="button" role="checkbox" x-show="reply === 'yes'" x-bind:aria-checked="person.coming ? 'true' : 'false'" x-bind:aria-label="@js(__('jemput.attends', ['name' => '§'])).replace('§', person.name || i + 1)" x-on:click="person.coming = ! person.coming"><svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M4 10.5l4 4L16.5 6"/></svg></button>
                            <input type="text" x-bind:name="`people[${i}][name]`" x-model="person.name" maxlength="80" autocomplete="off" x-bind:required="i === 0" x-bind:aria-label="i ? @js(__('jemput.member')).replace(':n', i + 1) : @js(__('jemput.your.name'))" x-bind:placeholder="i ? @js(__('jemput.member')).replace(':n', i + 1) : @js(__('jemput.your.name'))">
                            <button type="button" x-show="i > 0" x-on:click="people.splice(i, 1)" x-bind:aria-label="@js(__('jemput.remove')).replace(':n', i + 1)"><svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg></button>
                        </div>
                    </template>
                    <button type="button" class="kad-choice kad-lebar" x-show="reply === 'yes' && people.length < max" x-on:click="add">{{ __('jemput.add') }}</button>
                    <p class="kad-kecil" x-show="reply === 'yes'">{{ trans_choice('jemput.max', $max, ['n' => $max]) }}</p>
                </fieldset>
                @unless ($rsvp)<label class="kad-medan">{{ __('jemput.phone') }}<input type="tel" name="phone" autocomplete="tel" value="{{ $input['phone'] ?? '' }}"></label>@endunless
                @if ($event->wishes_on)<label class="kad-medan">{{ __('jemput.wish') }}<textarea name="wish" rows="3" maxlength="500">{{ $wrong ? $input['wish'] : $rsvp?->wish }}</textarea></label>@endif
                <button class="kad-button kad-lebar" @disabled($preview)>{{ __('kad.send') }}</button>
                <p class="kad-kecil"><a class="underline" href="{{ lroute('polisi-privasi') }}#guests" target="_blank">{{ __('agree.reply') }}</a></p>
                @if ($preview)<p class="kad-kecil">{{ __('jemput.preview') }}</p>@endif
            </div>
        </form>
    @endif
</section>
