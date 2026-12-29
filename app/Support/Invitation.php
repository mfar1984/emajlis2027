<?php

namespace App\Support;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;

/**
 * Isi kad digital satu majlis sebenar, dalam bahasa yang dipilih oleh tuan rumah.
 */
class Invitation
{
    use Localizable;

    public function __construct(private readonly CardCatalog $catalog) {}

    /**
     * Reka bentuk yang dipakai, termasuk kad yang sudah tidak dijual tetapi masih dimiliki.
     * Kad yang aktif sebelum staf mengubah rekaannya kekal dengan rupa ketika itu.
     *
     * @return array<string, mixed>|null
     */
    public function design(Event $event): ?array
    {
        return $event->draft ?? match (true) {
            ! $event->card => null,
            $event->card_version !== null => $this->catalog->kept($event->card, $event->card_version) ?? $this->catalog->everything()->get($event->card),
            default => $this->catalog->everything()->get($event->card),
        };
    }

    /**
     * Medan yang sama seperti CardCatalog::sample(), tetapi tiada satu pun isi contoh yang tertinggal.
     *
     * @param  string|null  $locale  Bahasa lain daripada bahasa kad, contohnya bahasa dashboard tuan rumah
     * @return array<string, mixed>
     */
    public function content(Event $event, ?string $locale = null): array
    {
        return $this->withLocale($locale ?? $event->locale, function () use ($event) {
            $at = $event->localStart()?->locale(app()->getLocale());
            $card = $this->design($event);
            // Contoh milik kad (nama, jenis majlis) tidak boleh muncul pada kad pelanggan.
            $own = $this->catalog->personal([...$card ?? [], 'slug' => $event->card, 'sample' => []], ['type' => $event->type, 'type_name' => $event->type_name, 'name' => $event->name, 'date' => $at?->toDateString(), 'venue' => $event->venue]);
            $range = $at ? $this->clock($at) : null;

            return [
                ...$own,
                'at' => $at?->toIso8601String(),
                'date' => $at?->isoFormat('LL') ?? __('jemput.date.later'),
                'day' => $at?->isoFormat('dddd, LL') ?? __('jemput.date.later'),
                'time' => $range && $event->ends ? __('jemput.time.range', ['from' => $range, 'to' => $this->clock($event->ends)]) : $range,
                'by' => $event->hosts,
                'venue' => $event->venue,
                'place' => $event->address,
                'programme' => array_map(fn (array $row) => ['time' => $this->clock($row['time']), 'what' => $row['what']], $event->programme ?? []),
                'photo' => $event->photo ? $this->fileUrl($event, 'photo') : null,
            ];
        });
    }

    /**
     * Alamat fail milik kad ini. Versi berubah apabila failnya diganti.
     */
    public function fileUrl(Event $event, string $field): string
    {
        return route('kad.fail', [$event->slug, $field === 'photo' ? 'photo' : 'qr']).'?v='.substr(md5((string) $event->$field), 0, 8);
    }

    /**
     * Lokasi tempat majlis untuk Google Maps dan Waze.
     *
     * @return array<string, string>
     */
    public function maps(Event $event): array
    {
        if (! $event->map_on) {
            return [];
        }

        if ($event->pin) {
            return [
                'Google Maps' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($event->pin),
                'Waze' => 'https://waze.com/ul?ll='.rawurlencode($event->pin).'&navigate=yes',
            ];
        }

        // Majlis tanpa pin, termasuk yang dibuat sebelum pin wujud, dicari dengan nama dan alamatnya.
        $place = rawurlencode(implode(', ', array_filter([$event->venue, $event->address])));

        return $place ? [
            'Google Maps' => "https://www.google.com/maps/search/?api=1&query=$place",
            'Waze' => "https://waze.com/ul?q=$place&navigate=yes",
        ] : [];
    }

    /**
     * Mesej WhatsApp yang membawa pautan kad.
     */
    public function message(Event $event, string $url, bool $reminder = false): string
    {
        return $this->withLocale($event->locale, function () use ($event, $url, $reminder) {
            $content = $this->content($event);

            return __($reminder ? 'jemput.remind' : 'jemput.message', [
                'kind' => $content['kind'], 'name' => $event->name, 'date' => implode(', ', array_filter([$content['day'], $content['time']])),
                'venue' => $event->venue ?? __('jemput.venue.later'),
            ])."\n$url";
        });
    }

    /**
     * Gambar pratonton 1200x630 untuk WhatsApp dan media sosial, kerana ramai daripadanya tidak membaca WebP.
     */
    public function shareImage(Event $event): ?string
    {
        $card = $this->design($event);
        $cover = $card['cover'] ?? null;

        if (! $cover || ! function_exists('imagecreatefromwebp')) {
            return null;
        }

        $disk = Storage::disk('local');
        $path = "kongsi/{$card['slug']}-".filemtime($cover).($event->card_version ? "-$event->card_version" : '').'.jpg';

        if (! $disk->exists($path)) {
            $art = imagecreatefromwebp($cover);
            $image = imagecreatetruecolor(1200, 630);
            [$red, $green, $blue] = sscanf($card['colours']['wall'], '#%02x%02x%02x');
            imagefill($image, 0, 0, imagecolorallocate($image, $red, $green, $blue));
            $width = (int) round(imagesx($art) * 630 / imagesy($art));
            imagecopyresampled($image, $art, (int) ((1200 - $width) / 2), 0, 0, 0, $width, 630, imagesx($art), imagesy($art));
            ob_start();
            imagejpeg($image, null, 86);
            $disk->put($path, ob_get_clean());
        }

        return $disk->path($path);
    }

    private function clock(CarbonImmutable|string $time): string
    {
        $time = is_string($time) ? CarbonImmutable::createFromFormat('H:i', $time)->locale(app()->getLocale()) : $time;

        return $time->isoFormat(['ms' => 'h.mm A', 'zh' => 'Ah:mm'][app()->getLocale()] ?? 'h:mm A');
    }
}
