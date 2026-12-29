<?php

namespace App\Support;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Peraturan isi kad dan kamera yang dikongsi oleh dashboard pelanggan dan panel admin, supaya kedua-duanya menerima nilai yang sama.
 */
class EventForm
{
    public const IMAGE = ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'];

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
            'album_view' => ['required', Rule::in(Album::VIEWS)],
            'album_at' => ['nullable', 'required_if:album_view,later', 'date_format:Y-m-d\TH:i'],
            'album_review' => ['required', 'boolean'],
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
