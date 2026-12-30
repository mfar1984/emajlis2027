@props(['event'])
@php($opens = ($event->album_at ?? $event->starts_at?->addDay())?->setTimezone(config('admin.timezone'))->format('Y-m-d\TH:i'))
{{-- Tetapan kamera dan siapa yang melihat album. --}}
<form method="post" action="{{ lroute('urus.album', ['event' => $event]) }}" x-data="{ view: @js(old('album_view', $event->album_view)) }" id="tetapan">
    @csrf
    <input type="hidden" name="dulu" value="{{ old('dulu', json_encode(['shots' => $event->shots, 'film_tone' => $event->film_tone, 'photo_stamp' => (int) $event->photo_stamp, 'photo_share' => (int) $event->photo_share, 'photo_frame' => $event->photo_frame, 'album_view' => $event->album_view, 'album_at' => (string) $opens, 'album_review' => (int) $event->album_review, 'recap_show' => (int) $event->recap_show, 'voice_on' => (int) $event->voice_on])) }}">
    <div class="d-fm">
        <label class="d-f">{{ __('album.shots') }}
            <select name="shots">@foreach (collect(config('site.camera.shots'))->push($event->shots)->unique()->sort() as $n)<option value="{{ $n }}" @selected((int) old('shots', $event->shots) === $n)>{{ __('album.shots.n', ['n' => $n]) }}</option>@endforeach</select>
        </label>
        <label class="d-f">{{ __('album.tone') }}
            <select name="film_tone">@foreach (['choose', ...App\Support\Album::TONES] as $tone)<option value="{{ $tone }}" @selected(old('film_tone', $event->film_tone) === $tone)>{{ __($tone === 'choose' ? 'album.tone.choose' : "tone.$tone") }}</option>@endforeach</select>
        </label>
        <label class="d-f d-w">{{ __('album.view') }}
            <select name="album_view" x-model="view">@foreach (App\Support\Album::VIEWS as $view)<option value="{{ $view }}">{{ __("album.view.$view") }}</option>@endforeach</select>
        </label>
        <label class="d-f d-w" x-show="view === 'later'" x-cloak>{{ __('album.at') }}
            <input type="datetime-local" name="album_at" value="{{ old('album_at', $opens) }}" x-bind:required="view === 'later'" @error('album_at') aria-invalid="true" @enderror>
            <span class="d-err">{{ $errors->first('album_at') }}</span>
        </label>
        <div class="d-w"><x-customer.switch name="photo_stamp" :on="old('photo_stamp', $event->photo_stamp)" :title="__('album.stamp')" :about="__('album.stamp.about')" /></div>
        <div class="d-w"><x-customer.switch name="photo_share" :on="old('photo_share', $event->photo_share)" :title="__('album.share')" :about="__('album.share.about')" />
            <fieldset class="d-frame"><legend>{{ __('album.frame') }}</legend>
                <div class="d-gaya-semua">@foreach (App\Support\ShareFrame::STYLES as $style)<label class="d-opt d-gaya"><input type="radio" name="photo_frame" value="{{ $style }}" @checked(old('photo_frame', $event->photo_frame) === $style)><img src="{{ asset("images/frame-$style.webp") }}" alt="" width="360" height="500" loading="lazy"><b>{{ __("frame.$style") }}</b></label>@endforeach</div>
            </fieldset>
        </div>
        <div class="d-w"><x-customer.switch name="album_review" :on="old('album_review', $event->album_review)" :title="__('album.review')" :about="__('album.review.about')" /></div>
        <div class="d-w"><x-customer.switch name="voice_on" :on="old('voice_on', $event->voice_on)" :title="__('album.voice')" :about="__('album.voice.about', ['n' => config('site.camera.seconds')])" /></div>
        @if (App\Support\Recap::available($event))<div class="d-w"><x-customer.switch name="recap_show" :on="old('recap_show', $event->recap_show)" :title="__('album.video')" :about="__('album.video.about')" /></div>@endif
    </div>
    <button class="d-btn d-pri d-mt">{{ __('urus.save') }}</button>
</form>
