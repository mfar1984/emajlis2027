<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\CameraController;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Media;
use App\Support\Album;
use App\Support\QrSvg;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Album dan tetapan kamera satu majlis, untuk tuan rumah.
 */
class AlbumController extends Controller
{
    private const TABS = ['photos', 'starred', 'greetings', 'hidden'];

    public function index(Request $request, Event $event): View
    {
        if (! $event->plan) {
            return view('customer.album-locked', ['event' => $event]);
        }

        $tab = in_array($request->query('show'), self::TABS, true) ? $request->query('show') : self::TABS[0];
        $counts = $event->media()->toBase()->selectRaw("count(case when kind <> 'voice' and hidden_at is null then 1 end) as gambar, count(case when starred_at is not null then 1 end) as kegemaran, count(case when kind = 'voice' then 1 end) as suara, count(case when hidden_at is not null then 1 end) as tersorok, coalesce(sum(size), 0) as saiz")->first();
        $wishes = $event->rsvps()->whereNotNull('wish');

        return view('customer.album', [
            'event' => $event,
            'tab' => $tab,
            'counts' => ['photos' => (int) $counts->gambar, 'starred' => (int) $counts->kegemaran, 'greetings' => $counts->suara + (clone $wishes)->count(), 'hidden' => (int) $counts->tersorok],
            'size' => $counts->saiz / 1_048_576,
            'any' => $event->media()->exists(),
            'shots' => $tab === 'greetings' ? null : $event->media()->when(true, fn ($media) => match ($tab) {
                'starred' => $media->whereNotNull('starred_at'),
                'hidden' => $media->whereNotNull('hidden_at'),
                default => $media->where('kind', '<>', 'voice')->whereNull('hidden_at'),
            })->orderByDesc('id')->paginate(72, pageName: 'page')->withQueryString(),
            'voices' => $tab === 'greetings' ? $event->media()->where('kind', 'voice')->orderByDesc('id')->paginate(40, pageName: 'voices')->withQueryString() : collect(),
            'wishes' => $tab === 'greetings' ? $wishes->latest('answered_at')->latest('id')->paginate(40, ['name', 'wish'], 'wishes_page')->withQueryString() : collect(),
        ]);
    }

    public function settings(Request $request, Event $event): RedirectResponse
    {
        abort_unless((bool) $event->plan, 403);
        $data = $request->validate([
            'shots' => ['required', 'integer', Rule::in([...config('site.camera.shots'), $event->shots])],
            'film_tone' => ['required', Rule::in(['choose', ...Album::TONES])],
            'album_view' => ['required', Rule::in(Album::VIEWS)],
            'album_at' => ['nullable', 'required_if:album_view,later', 'date_format:Y-m-d\TH:i'],
            'album_review' => ['required', 'boolean'],
        ], ['album_at' => __('album.error.at')]);

        $data['album_at'] = $data['album_view'] === 'later' ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['album_at'], config('admin.timezone'))->utc() : null;
        // Hanya ubah apa yang ditukar dalam borang ini. Tab lama yang masih terbuka tidak boleh membuka semula album yang sudah ditutup.
        $before = json_decode((string) $request->string('dulu'), true) ?: [];
        $same = fn (string $field) => array_key_exists($field, $before) && (string) $before[$field] === (string) $request->input($field);
        $kept = array_filter(['shots', 'film_tone', 'album_review'], $same);
        $event->update(Arr::except($data, [...$kept, ...$same('album_view') && $same('album_at') ? ['album_view', 'album_at'] : []]));

        return back()->with('done', __('urus.saved'));
    }

    public function file(Request $request, Event $event, Media $media): HttpResponse
    {
        return Album::response($media, match (true) {
            $request->boolean('small') => 'thumb',
            $request->boolean('plain') => 'untoned',
            default => 'path',
        }, $request->boolean('download'));
    }

    public function mark(Request $request, Event $event, Media $media): JsonResponse
    {
        $data = $request->validate(['starred' => ['sometimes', 'boolean'], 'hidden' => ['sometimes', 'boolean']]);

        foreach ($data as $field => $on) {
            $media->{"{$field}_at"} = $on ? $media->{"{$field}_at"} ?? now() : null;
        }

        // Gambar yang disorok juga hilang dari skrin dewan, dan gambar yang ditunjukkan semula dinilai seperti gambar baharu.
        if ($media->isDirty('hidden_at')) {
            $media->on_screen = $media->hidden_at ? false : null;
        }

        $media->save();

        return response()->json(['starred' => $media->starred_at !== null, 'hidden' => $media->hidden_at !== null]);
    }

    public function destroy(Event $event, Media $media): JsonResponse
    {
        $media->delete();

        return response()->json(['deleted' => true]);
    }

    public function zip(Request $request, Event $event): HttpResponse
    {
        abort_unless((bool) $event->plan, 404);

        return Album::zip($event, match ($request->query('only')) {
            'plain' => 'original',
            'starred' => 'starred',
            default => 'all',
        });
    }

    /**
     * Kad QR A6 untuk setiap meja, empat sehelai A4. Tanpa pelan meja, satu kad umum diulang.
     */
    public function cards(Request $request, Event $event): View
    {
        abort_unless((bool) $event->plan, 404);
        $tables = collect($event->floor)->where('kind', 'table')->sortBy('label', SORT_NATURAL)->values();

        return view('customer.qr', [
            'event' => $event,
            'tables' => $tables,
            'cards' => $tables->isEmpty()
                ? array_fill(0, max(4, min(200, $request->integer('copies', 4))), ['label' => null, 'tag' => null, 'qr' => 0])
                : $tables->map(fn (array $table, int $at) => ['label' => $table['label'], 'tag' => $table['tag'] ?? null, 'qr' => $at])->all(),
            'codes' => $tables->isEmpty() ? [QrSvg::make($event->cameraUrl())] : $tables->map(fn (array $table) => QrSvg::make($event->cameraUrl($table['id'])))->all(),
        ]);
    }

    public function preview(Event $event, CameraController $camera): Response
    {
        abort_unless((bool) $event->plan, 404);
        app()->setLocale($event->locale);

        return $camera->camera($event, preview: true);
    }
}
