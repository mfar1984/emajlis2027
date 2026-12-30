<?php

namespace App\Support;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Peraturan isi kad dan kamera yang dikongsi oleh dashboard pelanggan dan panel admin, supaya kedua-duanya menerima nilai yang sama.
 */
class EventForm
{
    public const IMAGE = ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'];

    /**
     * Permulaan bagi acara kamera sahaja. Tetamunya datang untuk bergambar, jadi mereka terus boleh melihat dan menyimpan gambar.
     * Tuan rumah boleh menutup album itu dalam tetapan kamera.
     */
    /** Jenis yang namanya ditaip sendiri dalam events.type_name. */
    public const OTHER = 'lain';

    public const CAMERA_ONLY = ['camera_only' => true, 'rsvp_on' => false, 'wishes_on' => false, 'album_view' => 'live'];

    /**
     * Jenis acara pada borang kamera sahaja: yang khas untuknya dahulu, kemudian semua jenis majlis.
     *
     * @return list<string>
     */
    public static function cameraTypes(): array
    {
        return array_keys([...config('site.camera_occasions'), ...app(CardCatalog::class)->occasions()]);
    }

    /**
     * Jenis majlis untuk majlis berkad. Jenis semasa kekal boleh disimpan, kerana staf boleh memilih jenis yang tiada dalam menu kad.
     *
     * @return list<string>
     */
    public static function cardTypes(?Event $event = null): array
    {
        return array_values(array_unique([...array_keys(app(CardCatalog::class)->occasions()), ...array_filter([$event?->type]), self::OTHER]));
    }

    public static function typeName(string $type, ?string $own = null): string
    {
        return $type === self::OTHER && filled($own) ? $own : __("occasions.$type");
    }

    /**
     * Nama jenis majlis yang ditaip sendiri. Ia diabaikan bagi jenis yang lain.
     *
     * @return list<string>
     */
    public static function ownType(string $field = 'type'): array
    {
        return ['nullable', "required_if:$field,".self::OTHER, 'string', 'max:40'];
    }

    /**
     * Peraturan dan teks ralat borang kamera sahaja. Tarikh diwajibkan, kerana ia menentukan bila kamera dibuka.
     *
     * @return array{array<string, array<int, mixed>>, array<string, string>}
     */
    public static function cameraOnly(Request $request, string $from): array
    {
        return [[
            'type' => ['required', Rule::in(self::cameraTypes())],
            'type_name' => self::ownType(),
            'name' => ['required', 'string', 'max:60'],
            'date' => ['bail', 'required', 'date_format:Y-m-d', "after_or_equal:$from", 'before:+10 years', self::eve($request->input('type'))],
        ], ['type' => __('tempah.error.type'), 'type_name' => __('tempah.error.type_name'), 'name' => __('gambar.error.name'), 'date.required' => __('gambar.error.date'), 'date.date_format' => __('gambar.error.date'), 'date.after_or_equal' => __('tempah.error.date'), 'date.before' => __('gambar.error.date')]];
    }

    /**
     * Kamera dibuka mulai 12 pagi pada tarikh acara, jadi countdown pada 1 Januari akan menutupnya semasa orang menunggu tengah malam.
     * Tarikh beberapa hari sebelum 31 Disember pula membuatkan skrin dewan mengira ke tengah malam yang salah.
     */
    public static function eve(mixed $type): Closure
    {
        return function (string $field, mixed $value, Closure $fail) use ($type) {
            if ($type === 'countdown' && in_array(substr($value, 5), ['12-26', '12-27', '12-28', '12-29', '12-30', '01-01'], true)) {
                $fail(__('gambar.error.eve'));
            }
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function card(Event $event): array
    {
        return [
            'hosts' => ['nullable', 'string', 'max:120'],
            'locale' => ['required', Rule::in([...array_keys(site_locales()), $event->locale])],
            'ends' => ['nullable', 'date_format:H:i'],
            'address' => ['nullable', 'string', 'max:300', self::noLink(...)],
            'pin' => ['nullable', 'string', function (string $field, mixed $value, Closure $fail) {
                if (is_string($value) && ! MapPlace::point($value)) {
                    $fail(__('lokasi.error.pin'));
                }
            }],
            'programme' => ['nullable', 'array', 'max:20'],
            'programme.*.time' => ['nullable', 'date_format:H:i'],
            'programme.*.what' => ['nullable', 'string', 'max:80'],
            'gift_bank' => ['nullable', 'string', 'max:40'],
            'gift_name' => ['nullable', 'string', 'max:80'],
            'gift_account' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 \-]+$/'],
        ];
    }

    /**
     * Pautan peta bukan alamat: tetamu akan melihatnya pada kad, dan ia tidak menjadi pin.
     */
    public static function noLink(string $field, mixed $value, Closure $fail): void
    {
        if (is_string($value) && MapPlace::hasLink($value)) {
            $fail(__('lokasi.error.address'));
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function camera(Event $event): array
    {
        return [
            'shots' => ['required', 'integer', Rule::in([...config('site.camera.shots'), $event->shots])],
            'film_tone' => ['required', Rule::in(['choose', ...Album::TONES])],
            'photo_stamp' => ['sometimes', 'required', 'boolean'],
            'photo_share' => ['sometimes', 'required', 'boolean'],
            'photo_frame' => ['sometimes', 'required', Rule::in(ShareFrame::STYLES)],
            'album_view' => ['required', Rule::in(Album::VIEWS)],
            'album_at' => ['nullable', 'required_if:album_view,later', 'date_format:Y-m-d\TH:i'],
            'album_review' => ['required', 'boolean'],
            'voice_on' => ['sometimes', 'required', 'boolean'],
            'recap_show' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * Buang baris yang belum lengkap, dan susun mengikut masa.
     *
     * @param  array<int, array{time?: string|null, what?: string|null}>|null  $rows
     * @return array<int, array{time: string, what: string}>
     */
    public static function programme(?array $rows): array
    {
        return collect($rows ?? [])->filter(fn (array $row) => ($row['time'] ?? null) && ($row['what'] ?? null))
            ->sortBy('time')->map(fn (array $row) => ['time' => $row['time'], 'what' => $row['what']])->values()->all();
    }

    /**
     * Masa album dibuka kepada tetamu sebagai UTC. Hanya bermakna apabila tuan rumah memilih masa tertentu.
     */
    public static function albumAt(string $view, ?string $at): ?CarbonImmutable
    {
        return $view === 'later' ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $at, config('admin.timezone'))->utc() : null;
    }
}
