<?php

namespace App\Support;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Masa kamera dibuka dan ditutup, dan butang untuk menutup, membuka semula atau melanjutkannya. Dikongsi oleh dashboard pelanggan dan panel admin.
 */
class CameraHours
{
    /** Jam yang ditawarkan oleh butang lanjutkan dan buka semula. */
    public const HOURS = [1, 3];

    /** Paling awal sebelum hari acara, dan paling lama kamera dibuka, dalam hari. */
    public const EARLY = 7;

    public const LONGEST = 14;

    private const FORMAT = 'Y-m-d\TH:i';

    public static function change(Request $request, Event $event): void
    {
        $data = $request->validate([
            'do' => ['required', Rule::in(['set', 'reset', 'close', 'open', 'extend'])],
            'from' => ['bail', 'exclude_unless:do,set', 'required', 'date_format:'.self::FORMAT],
            'until' => ['bail', 'exclude_unless:do,set', 'required', 'date_format:'.self::FORMAT],
            'hours' => ['nullable', 'integer', Rule::in(self::HOURS)],
        ], ['from' => __('waktu.error.time'), 'until' => __('waktu.error.time')]);

        if (! $event->starts_at) {
            throw ValidationException::withMessages(['until' => __('kamera.undated')]);
        }

        match ($data['do']) {
            'set' => self::set($event, self::parse($data['from']), self::parse($data['until'])),
            'reset' => $event->forceFill(['camera_from' => null, 'camera_until' => null, 'camera_closed_at' => null])->save(),
            'close' => $event->cameraOpen() && $event->forceFill(['camera_closed_at' => now()])->save(),
            'open' => self::open($event, (int) ($data['hours'] ?? self::HOURS[0])),
            // Halaman yang lama dibuka mungkin belum tahu kamera sudah ditutup. Orang yang menekannya mahu kamera terus terbuka.
            'extend' => $event->cameraOpen()
                ? self::set($event, $event->cameraOpensAt(), $event->cameraClosesAt()->addHours((int) ($data['hours'] ?? self::HOURS[0])))
                : self::open($event, (int) ($data['hours'] ?? self::HOURS[0])),
        };
    }

    /**
     * Apa yang diperlukan oleh borang dan butang.
     *
     * @return array{state: string, from: string, until: string, custom: bool, resume: bool}
     */
    public static function of(Event $event): array
    {
        return [
            'state' => $event->cameraState(),
            'from' => $event->cameraOpensAt()?->format(self::FORMAT) ?? '',
            'until' => $event->cameraClosesAt()?->format(self::FORMAT) ?? '',
            'custom' => $event->camera_from !== null || $event->camera_until !== null || $event->camera_closed_at !== null,
            // Ditutup dengan tangan sebelum masanya, jadi ia boleh disambung hingga masa tutup yang asal.
            'resume' => $event->camera_closed_at !== null && $event->cameraClosesAt()->isFuture(),
        ];
    }

    /**
     * Buka sekarang. Sebelum masanya, atau selepas ditutup dengan tangan, masa tutup yang dijadualkan kekal.
     */
    private static function open(Event $event, int $hours): void
    {
        if ($event->cameraOpen()) {
            return;
        }

        $now = CarbonImmutable::now(config('admin.timezone'))->startOfMinute();
        $from = $event->cameraOpensAt()->min($now);

        if ($event->cameraClosesAt()->isFuture()) {
            self::set($event, $from, $event->cameraClosesAt(), typed: false);

            return;
        }

        $until = $now->addHours($hours);
        self::set($event, $until->gt($from->addDays(self::LONGEST)) ? $now : $from, $until, typed: false);
    }

    /**
     * Masa yang sama dengan masa asal disimpan sebagai null, supaya ia terus mengikut tarikh acara.
     */
    private static function set(Event $event, CarbonImmutable $from, CarbonImmutable $until, bool $typed = true): void
    {
        $day = $event->localStart()->startOfDay();
        [$first, $last] = $event->usualHours();
        $date = fn (CarbonImmutable $at) => $at->locale(app()->getLocale())->isoFormat('LL');

        $errors = array_filter([
            'from' => $from->lt($day->subDays(self::EARLY)) ? __('waktu.error.early', ['n' => self::EARLY]) : null,
            'until' => match (true) {
                $until->lte($from) => __('waktu.error.order'),
                $until->lte($day) => __('waktu.error.before', ['date' => $date($day)]),
                $until->gt($from->addDays(self::LONGEST)) => __('waktu.error.long', ['n' => self::LONGEST]),
                $event->albumUntil() && $until->gt($event->albumUntil()->endOfDay()) => __('waktu.error.album', ['date' => $date($event->albumUntil())]),
                // Kamera yang ditutup sebelum tengah malam akan terlepas saat yang ditunggu oleh semua orang.
                $typed && $event->countsTo() && $until->lte($event->countsTo()) => __('waktu.error.countdown'),
                default => null,
            },
        ]);

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $event->forceFill([
            'camera_from' => $from->eq($first) ? null : $from->utc(),
            'camera_until' => $until->eq($last) ? null : $until->utc(),
            'camera_closed_at' => null,
        ])->save();
    }

    private static function parse(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!'.self::FORMAT, $value, config('admin.timezone'));
    }
}
