<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\Album;
use App\Support\GuestName;
use App\Support\ScreenDecor;
use App\Support\ShareFrame;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Kamera tetamu dan album yang boleh mereka lihat. Seperti kad, ia tanpa sesi dan log masuk.
 */
class CameraController extends Controller
{
    use FindsCards;

    public function camera(Event $event, ?string $table = null, bool $preview = false, ?Closure $logo = null): Response
    {
        return $this->guarded(response()->view('kad.kamera', [
            'event' => $event,
            'table' => $this->table($event, $table),
            'open' => $preview || $event->cameraOpen(),
            'preview' => $preview,
            'frame' => ShareFrame::of($event, $logo),
            'setup' => [
                'slug' => $preview ? "cuba-$event->id" : $event->slug,
                'post' => $event->cameraUrl(),
                'hours' => $preview ? null : ['url' => route('kad.waktu', $event->slug), ...self::hours($event)],
                'names' => $preview ? null : route('kad.nama', $event->slug),
                'preview' => $preview,
                // Acara kamera sahaja: kamera terbuka terus, dan nama tidak diwajibkan.
                'quick' => $event->camera_only,
                'wish' => $event->takesWishes(),
                'open' => $preview || $event->cameraOpen(),
                'shots' => $event->shots,
                'tones' => Album::tones($event),
                'table' => $table,
                'voices' => $event->voice_on ? config('site.camera.voices') : 0,
                'seconds' => config('site.camera.seconds'),
                // Ruang untuk medan borang yang lain dalam permintaan yang sama.
                'bytes' => $bytes = (int) (min(UploadedFile::getMaxFilesize(), 8 * 1024 * 1024) * .92),
                // Gambar dengan kesan dihantar bersama gambar asalnya, jadi kedua-duanya mesti muat dalam satu permintaan.
                'pair' => (int) min($bytes, (ini_parse_quantity((string) ini_get('post_max_size')) ?: PHP_INT_MAX) * .46),
                'stamp' => $event->photo_stamp ? ['name' => $event->name, 'zone' => config('admin.timezone')] : null,
                'retouch' => (bool) config('site.camera.retouch'),
                'text' => collect(['left', 'none', 'name', 'taken', 'waiting', 'sending', 'sent', 'failed', 'blocked', 'preview', 'nomic', 'full', 'original', 'effectloading', 'effectslow', 'effectfailed', 'lightback', 'lightfront', 'lightnone', 'closed', 'closing'])->mapWithKeys(fn (string $key) => [$key => __("kamera.say.$key")])->put('booth', __('booth.about')),
            ],
        ]));
    }

    public function show(Request $request, string $slug): Response
    {
        $event = $this->withCamera($slug);

        return $this->camera($event, is_string($request->query('m')) ? $request->query('m') : null);
    }

    /**
     * Ditanya setiap minit oleh kamera yang terbuka, supaya ia berhenti apabila tuan rumah menutup kamera atau melanjutkan masanya.
     */
    public function state(string $slug): JsonResponse
    {
        return response()->json(self::hours($this->withCamera($slug)), headers: ['Cache-Control' => 'no-store']);
    }

    /**
     * Ditanya apabila tetamu menaip namanya. Telefon meneruskan tanpa jawapan jika talian terputus, jadi ini tidak pernah menghalang kamera.
     */
    public function name(Request $request, string $slug): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        $event = $this->withCamera($slug);
        abort_unless($event->cameraOpen(), 403);
        $data = validator($request->all(), [
            'name' => ['required', 'string', 'max:80'],
            'device' => ['required', 'string', 'regex:/^[A-Za-z0-9]{32}$/'],
        ])->validate();

        return response()->json(['free' => GuestName::claim($event, $data['name'], $data['device'])], headers: ['Cache-Control' => 'no-store']);
    }

    /**
     * Baki masa dalam saat, bukan waktu jam, kerana jam telefon tetamu mungkin salah.
     *
     * @return array{open: bool, left: int|null, until: string|null}
     */
    private static function hours(Event $event): array
    {
        $open = $event->cameraOpen();

        return ['open' => $open, 'left' => $open ? (int) now()->diffInSeconds($event->cameraClosesAt()) : null, 'until' => $open ? $event->cameraTime('closes') : null];
    }

    /**
     * Telefon menghantar semula apa-apa yang gagal, jadi kod jawapan penting: 4xx (selain 429) bermaksud jangan cuba lagi.
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        // Tiada sesi untuk membawa ralat kembali ke borang, jadi jawapannya sentiasa JSON.
        $request->headers->set('Accept', 'application/json');
        $event = $this->withCamera($slug);
        abort_unless($event->takesUploads(), 403);

        $data = validator($request->all(), [
            'kind' => ['required', 'string', Rule::in(['photo', 'voice'])],
            'guest' => [$event->camera_only ? 'nullable' : 'required', 'string', 'max:80'],
            'wish' => ['nullable', 'string'],
            'device' => ['required', 'string', 'regex:/^[A-Za-z0-9]{32}$/'],
            'key' => ['required', 'string', 'regex:/^[A-Za-z0-9]{20,40}$/'],
            'tone' => ['nullable', 'string', Rule::in(Album::TONES)],
            'seconds' => ['nullable', 'integer'],
            'table' => ['nullable', 'string', 'max:12'],
            'age' => ['nullable', 'integer'],
            'file' => ['required', 'file', 'max:'.($request->input('kind') === 'voice' ? 2048 : 8192), function (string $field, mixed $file, callable $fail) use ($request) {
                if (! $file instanceof UploadedFile || ! Album::readable($file, (string) $request->input('kind'))) {
                    $fail(__('kamera.say.failed'));
                }
            }],
        ])->stopOnFirstFailure()->validate();

        // Halaman yang dibuka sebelum tuan rumah menutup nota suara masih mempunyai butang rakam.
        abort_if($data['kind'] === 'voice' && ! $event->voice_on, 403);

        // Halaman yang dibuka sebelum versi ini tidak menghantar umur gambar, dan gambarnya diterima seperti dahulu.
        if (isset($data['age']) && $event->tookLate((int) $data['age'])) {
            return response()->json(['closed' => true, 'left' => Album::left($event, $data['device'], $data['kind']), 'hours' => self::hours($event)], 403, ['Cache-Control' => 'no-store']);
        }

        // Tona yang dipilih tuan rumah mengatasi apa yang dihantar oleh telefon.
        $tone = in_array($data['tone'] ?? null, Album::tones($event), true) ? $data['tone'] : Album::tones($event)[0];
        $photo = $data['kind'] === 'photo';
        $kept = Album::add($event, $data['file'], [
            'kind' => $data['kind'], 'guest' => trim($data['guest'] ?? '') ?: null, 'device' => $data['device'], 'key' => $data['key'],
            // Ucapan yang terlalu panjang dipotong, kerana gambarnya tidak patut hilang disebabkannya.
            'wish' => $photo && $event->camera_only ? (Str::substr(Str::squish($data['wish'] ?? ''), 0, config('site.camera.wish')) ?: null) : null,
            'tone' => $photo ? $tone : null, 'table' => $this->table($event, $data['table'] ?? null),
            'seconds' => $photo ? null : max(1, min((int) ($data['seconds'] ?? 1), config('site.camera.seconds'))),
        ], $photo ? $this->original($request) : null, $photo && $event->photo_stamp && is_a($request->file('stamp'), UploadedFile::class) ? $request->file('stamp') : null);

        return response()->json(['left' => Album::left($event, $data['device'], $data['kind']), 'full' => ! $kept, 'hours' => self::hours($event)], $kept ? 200 : 409, ['Cache-Control' => 'no-store']);
    }

    public function album(string $slug): Response
    {
        $event = $this->withCamera($slug);
        $open = $event->guestsMayView();

        return $this->guarded(response()->view('kad.album', [
            'event' => $event,
            'open' => $open,
            'frame' => ShareFrame::of($event),
            'photos' => $open ? $event->media()->where('kind', 'photo')->whereNull('hidden_at')->orderByDesc('id')->simplePaginate(60, pageName: 'halaman') : null,
        ]));
    }

    public function photo(Request $request, string $slug, string $media): HttpResponse
    {
        $event = $this->withCamera($slug);
        abort_unless($event->guestsMayView(), 404);
        $photo = $event->media()->where('kind', 'photo')->whereNull('hidden_at')->findOrFail($media);

        return Album::response($photo, $request->boolean('small') ? 'thumb' : 'path', $request->boolean('download'), guest: true, inline: $request->boolean('share'));
    }

    /**
     * Logo pada frame gambar yang dikongsi. Latar skrin dewan tidak boleh dibuka dari sini.
     */
    public function logo(string $slug, string $file): HttpResponse
    {
        $event = $this->withCamera($slug);
        abort_unless($event->photo_share && in_array($file, ShareFrame::logos($event), true), 404);

        return ScreenDecor::response($event, $file);
    }

    /**
     * Gambar yang sama sebelum kesan "Cantik" dipakai dalam telefon. Jika ia rosak, gambar tetamu tetap disimpan tanpanya.
     */
    private function original(Request $request): ?UploadedFile
    {
        $file = $request->file('original');

        return $file instanceof UploadedFile && $file->isValid() && $file->getSize() <= 8192 * 1024 && Album::readable($file, 'photo') ? $file : null;
    }

    private function withCamera(string $slug): Event
    {
        $event = $this->find($slug);
        abort_unless((bool) $event->plan, 404);

        return $event;
    }

    /**
     * Label meja daripada id dalam kod QR. Id yang tidak dikenali diabaikan, supaya QR lama masih membuka kamera.
     */
    private function table(Event $event, ?string $id): ?string
    {
        return $id ? (collect($event->floor)->where('kind', 'table')->firstWhere('id', $id)['label'] ?? null) : null;
    }

    private function guarded(Response $response): Response
    {
        return $response->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'same-origin', 'X-Frame-Options' => 'DENY']);
    }
}
