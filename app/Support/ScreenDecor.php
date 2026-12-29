<?php

namespace App\Support;

use App\Models\Event;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Latar, logo dan tulisan acara yang disusun oleh tuan rumah pada skrin dewan, di atas mana-mana gaya.
 *
 * Kedudukan logo dan tulisan ialah peratus ruang yang tinggal: 0 rapat ke kiri atau atas, 100 rapat ke kanan atau bawah.
 * Oleh itu logo tidak pernah terkeluar, walaupun skrin dewan lebih tinggi atau lebih lebar daripada pratonton.
 */
class ScreenDecor
{
    public const LOGOS = 12;

    /** Lebar logo, dalam peratus lebar skrin 16:9. */
    public const SIZES = [3, 60];

    public const FADE = 80;

    /** Saiz tulisan acara, dalam peratus saiz asal gaya. */
    public const TEXT_SIZES = [40, 250];

    /** Jenis, nama dan jumlah gambar. Tanpa x dan y, tulisan duduk di tempat asal setiap gaya. */
    private const TEXT = ['on' => true, 'kind' => true, 'name' => true, 'count' => true, 'x' => null, 'y' => null, 'size' => 100];

    /** Tempat logo yang baru dimuat naik, supaya beberapa logo tidak bertindih. */
    private const SPOTS = [[50, 97], [34, 97], [66, 97], [18, 97], [82, 97], [50, 3], [34, 3], [66, 3], [18, 3], [82, 3], [2, 50], [98, 50]];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'back' => ['sometimes', 'nullable', Rule::in(['colour', 'photo'])],
            'colour' => ['sometimes', 'required', 'string', function (string $field, mixed $value, Closure $fail) {
                if (! is_string($value) || ! preg_match('/^#[0-9a-f]{6}$/Di', $value)) {
                    $fail(__('studio.error.colour'));
                }
            }],
            'fade' => ['sometimes', 'required', 'integer', 'between:0,'.self::FADE],
            'logos' => ['sometimes', 'array', 'max:'.self::LOGOS],
            'logos.*.id' => ['required', 'string', 'max:60'],
            'logos.*.x' => ['required', 'numeric', 'between:0,100'],
            'logos.*.y' => ['required', 'numeric', 'between:0,100'],
            'logos.*.size' => ['required', 'numeric', 'between:'.implode(',', self::SIZES)],
            'logos.*.plate' => ['required', 'boolean'],
            'text' => ['sometimes', 'array:'.implode(',', array_keys(self::TEXT))],
            ...array_fill_keys(['text.on', 'text.kind', 'text.name', 'text.count'], ['sometimes', 'required', 'boolean']),
            'text.x' => ['nullable', 'required_with:text.y', 'numeric', 'between:0,100'],
            'text.y' => ['nullable', 'required_with:text.x', 'numeric', 'between:0,100'],
            'text.size' => ['sometimes', 'required', 'numeric', 'between:'.implode(',', self::TEXT_SIZES)],
            'remove' => ['sometimes', 'required', 'string', 'max:60'],
            'back_file' => ['sometimes', 'required', ...EventForm::IMAGE],
            'logo_file' => ['sometimes', 'required', ...EventForm::IMAGE],
        ];
    }

    /**
     * Apa yang dilukis oleh skrin. Alamat fail dibina oleh skrin daripada id.
     *
     * @return array{back: ?string, colour: string, fade: int, file: ?string, light: bool, text: array{on: bool, kind: bool, name: bool, count: bool, x: ?float, y: ?float, size: float}, logos: list<array{id: string, x: float, y: float, size: float, plate: bool}>}
     */
    public static function of(Event $event): array
    {
        $kept = $event->screen_decor ?? [];
        $file = $kept['file'] ?? null;
        $back = $kept['back'] ?? null;
        $back = $back === 'photo' && ! $file ? null : $back;
        $colour = $kept['colour'] ?? CardLook::BACKS[7];
        $fade = $kept['fade'] ?? 0;

        return [
            'back' => $back, 'colour' => $colour, 'fade' => $fade, 'file' => $file ? CardLook::id($file) : null,
            'light' => $back === 'photo' ? self::light($kept['tone'] ?? '#808080', $fade) : self::light($colour),
            'text' => [...self::TEXT, ...$kept['text'] ?? []],
            'logos' => array_map(fn (array $logo) => ['id' => CardLook::id($logo['path']), 'x' => (float) $logo['x'], 'y' => (float) $logo['y'], 'size' => (float) $logo['size'], 'plate' => (bool) $logo['plate']], $kept['logos'] ?? []),
        ];
    }

    /**
     * Simpan yang diubah sahaja. Keadaan dibaca semula di bawah kunci, supaya dua orang boleh menyusun skrin serentak.
     *
     * @param  array<string, mixed>  $data  Sudah disahkan dengan rules()
     * @return bool False jika logo sudah cukup banyak
     */
    public static function save(Event $event, array $data): bool
    {
        $folder = "skrin/$event->id";
        [$photo, $logo] = array_map(fn (string $name) => ($data[$name] ?? null) instanceof UploadedFile ? $data[$name]->store($folder, 'local') : null, ['back_file', 'logo_file']);
        $tone = $photo ? CardLook::tone($data['back_file']) : null;
        $full = false;

        $old = DB::transaction(function () use ($event, $data, $photo, $logo, $tone, &$full) {
            $kept = Event::query()->lockForUpdate()->findOrFail($event->id)->screen_decor ?? [];
            $old = [];

            foreach (['back', 'colour', 'fade'] as $name) {
                if (array_key_exists($name, $data)) {
                    $kept[$name] = $name === 'fade' ? (int) $data[$name] : $data[$name];
                }
            }

            if ($text = $data['text'] ?? null) {
                $text = [...self::TEXT, ...$kept['text'] ?? [], ...$text];
                $kept['text'] = [...array_map(boolval(...), array_slice($text, 0, 4)), ...array_map(fn (mixed $value) => $value === null ? null : round((float) $value, 2), array_slice($text, 4))];
            }

            if ($photo) {
                $old[] = $kept['file'] ?? null;
                $kept = [...$kept, 'back' => 'photo', 'file' => $photo, 'tone' => $tone];
            }

            $moved = array_column($data['logos'] ?? [], null, 'id');
            $logos = [];

            foreach ($kept['logos'] ?? [] as $each) {
                $id = CardLook::id($each['path']);

                if ($id === ($data['remove'] ?? null)) {
                    $old[] = $each['path'];

                    continue;
                }

                $now = $moved[$id] ?? $each;
                $logos[] = ['path' => $each['path'], 'x' => round((float) $now['x'], 2), 'y' => round((float) $now['y'], 2), 'size' => round((float) $now['size'], 2), 'plate' => (bool) $now['plate']];
            }

            if ($logo && $full = count($logos) >= self::LOGOS) {
                $old[] = $logo;
            } elseif ($logo) {
                $taken = array_map(fn (array $each) => [(int) $each['x'], (int) $each['y']], $logos);
                [$x, $y] = array_values(array_filter(self::SPOTS, fn (array $spot) => ! in_array($spot, $taken, true)))[0] ?? [50, 50];
                $logos[] = ['path' => $logo, 'x' => $x, 'y' => $y, 'size' => 11, 'plate' => false];
            }

            $event->forceFill(['screen_decor' => array_filter([...$kept, 'logos' => $logos], fn (mixed $value) => $value !== null && $value !== []) ?: null])->save();

            return $old;
        });

        Storage::disk('local')->delete(array_filter($old));

        return ! $full;
    }

    /**
     * @return list<string>
     */
    public static function files(Event $event): array
    {
        return array_values(array_filter([$event->screen_decor['file'] ?? null, ...array_column($event->screen_decor['logos'] ?? [], 'path')]));
    }

    /**
     * Nama fail tidak pernah digunakan semula, jadi pelayar boleh menyimpannya.
     */
    public static function response(Event $event, string $id): BinaryFileResponse
    {
        $path = collect(self::files($event))->first(fn (string $path) => CardLook::id($path) === $id);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Sama ada tulisan di atas warna ini patut gelap. Gambar digelapkan dahulu sebanyak $fade peratus. */
    private static function light(string $colour, int $fade = 0): bool
    {
        [$red, $green, $blue] = array_map(hexdec(...), str_split(substr($colour, 1), 2));

        return ($red * .299 + $green * .587 + $blue * .114) * (1 - $fade / 100) > 150;
    }
}
