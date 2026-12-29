<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\CardPageController;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Song;
use App\Support\CardCatalog;
use App\Support\CardLook;
use App\Support\EventForm;
use App\Support\Invitation;
use App\Support\People;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Editor kad. Perubahan disimpan semasa pelanggan menaip, dan terus kelihatan kepada tetamu.
 */
class CardController extends Controller
{
    private const SWITCHES = ['rsvp_on', 'wishes_on', 'map_on', 'count_on', 'gift_on'];

    /** Rangka halaman di sekeliling Studio. */
    protected const FRAME = 'customer.dash';

    private const FILES = ['photo', 'gift_qr'];

    /** Gambar untuk rupa kad, disimpan dalam events.look_files. */
    private const LOOKS = ['back', 'seal'];

    public function __construct(private readonly CardCatalog $catalog, private readonly Invitation $invitation) {}

    public function edit(Event $event): View
    {
        $ceiling = $this->ceiling($event);
        $current = $this->invitation->design($event);
        $fixed = $this->fixed($event);
        $cards = $fixed ? collect() : $this->catalog->all();

        return view('customer.edit', [
            'event' => $event,
            'fixed' => $fixed,
            'frame' => static::FRAME,
            'urls' => $this->urls($event),
            'listen' => $this->songUrl(...),
            // Pilihan pertama bagi majlis aktif tanpa kamera terus dikunci.
            'once' => $event->active && ! $event->plan && ! $fixed && static::FRAME === self::FRAME,
            // Kad semasa sentiasa ada, walaupun ia sudah tidak dijual.
            'cards' => ($current ? $cards->merge([$current['slug'] => $current]) : $cards)->sortByDesc(fn (array $card) => $card['slug'] === $event->card),
            'fits' => fn (array $card) => $card['slug'] === $event->card || $ceiling === null || $ceiling >= $card['price'] * 100,
            'songs' => $this->songs($event)->with('category')->orderBy('title')->get(),
            'wishes' => $event->rsvps()->whereNotNull('wish')->latest('answered_at')->latest('id')->limit(200)->get(['id', 'name', 'wish', 'wish_hidden_at']),
            'state' => $this->state($event),
        ]);
    }

    public function update(Request $request, Event $event): JsonResponse|RedirectResponse
    {
        $fixed = $this->fixed($event);

        // Halaman yang dibuka sebelum bayaran, atau sebelum staf menukar rekaan, masih menghantar kad lama. Ia hanya ralat jika pelanggan mengubahnya.
        if ($fixed && $request->has('changed') && ! in_array('card', (array) $request->input('changed'), true)) {
            $request->request->remove('card');
        }

        // Pilihan rupa dihantar sebagai JSON yang membawa perubahan sahaja, supaya nombor dan suis kekal jenisnya.
        if (is_string($request->input('look'))) {
            $request->merge(['look' => json_decode($request->input('look'), true)]);
        }

        $data = $request->validate([
            'card' => [$fixed ? 'nullable' : 'required', 'string', function (string $field, mixed $value, callable $fail) use ($event, $fixed) {
                if ($fixed) {
                    return $value === $event->card ?: $fail(__('urus.error.card.fixed'));
                }

                $card = $this->catalog->find($value);
                $ceiling = $this->ceiling($event);

                if ($value !== $event->card && (! $card || ($ceiling !== null && $ceiling < $card['price'] * 100))) {
                    $fail(__('urus.error.card'));
                }
            }],
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::in(EventForm::cardTypes($event))],
            'type_name' => EventForm::ownType(),
            'date' => ['nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before:+10 years'],
            'time' => ['nullable', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:200', EventForm::noLink(...)],
            ...EventForm::card($event),
            'song_id' => ['nullable', 'integer', function (string $field, mixed $value, callable $fail) use ($event) {
                if (! $this->songs($event)->whereKey($value)->exists()) {
                    $fail(__('urus.error.song'));
                }
            }],
            'changed' => ['sometimes', 'array'],
            ...array_fill_keys(self::SWITCHES, ['required', 'boolean']),
            'photo' => ['nullable', ...EventForm::IMAGE],
            'gift_qr' => ['nullable', ...EventForm::IMAGE],
            ...CardLook::rules($this->catalog),
            ...array_fill_keys(['back_file', 'seal_file', 'gallery_file'], ['nullable', ...EventForm::IMAGE]),
            'gallery_order' => ['sometimes', 'array'],
        ], [
            'name' => __('tempah.error.name'), 'type' => __('tempah.error.type'), 'type_name' => __('tempah.error.type_name'), 'date' => __('urus.error.date'), 'time' => __('tempah.error.time'), 'ends' => __('tempah.error.time'),
            'gift_account' => __('urus.error.account'), 'photo' => __('urus.error.image'), 'gift_qr' => __('urus.error.image'),
            'hosts.max' => __('urus.error.long'), 'venue.max' => __('urus.error.long'), 'address.max' => __('urus.error.long'), 'gift_bank.max' => __('urus.error.long'), 'gift_name.max' => __('urus.error.long'),
            'programme.max' => __('urus.error.programme'), 'programme.*.time' => __('tempah.error.time'), 'programme.*.what' => __('urus.error.long'),
            ...array_fill_keys(['back_file', 'seal_file', 'gallery_file'], __('urus.error.image')), ...collect(CardLook::LONG)->mapWithKeys(fn (int $most, string $name) => ["look.$name.max" => __('urus.error.long')])->all(), 'look.reply_by' => __('urus.error.date'),
        ]);

        $values = collect($data)->except(['date', 'time', 'programme', 'changed', 'look', 'back_file', 'seal_file', 'gallery_file', 'gallery_order', ...self::FILES])->all();
        $values['starts_at'] = People::moment($data['date'] ?? null, $data['time'] ?? null);
        $values['song_id'] = $data['song_id'] ?? null;
        $values['programme'] = EventForm::programme($data['programme'] ?? null);

        // Dua orang boleh membuka editor ini serentak. Hanya medan yang diubah di sini disimpan, supaya kerja orang lain tidak ditulis semula.
        if (isset($data['changed'])) {
            // Tarikh dan masa disimpan bersama, jadi yang tidak diubah di sini diambil daripada nilai semasa.
            $now = $event->localStart();
            $values['starts_at'] = People::moment(
                in_array('date', $data['changed'], true) ? $data['date'] ?? null : $now?->format('Y-m-d'),
                in_array('time', $data['changed'], true) ? $data['time'] ?? null : $now?->format('H:i'),
            );
            $values = Arr::only($values, array_map(fn (mixed $field) => in_array($field, ['date', 'time'], true) ? 'starts_at' : (string) $field, $data['changed']));
        }

        if ($fixed) {
            unset($values['card']);
        }

        $old = [];

        foreach (self::FILES as $field) {
            if ($request->hasFile($field) || $request->boolean("{$field}_remove")) {
                $old[] = $event->$field;
                $values[$field] = $request->hasFile($field) ? $request->file($field)->store("kad/$event->id", 'local') : null;
            }
        }

        $old = [...$old, ...$this->dress($request, $event, $values, $data['look'] ?? [])];
        Storage::disk('local')->delete(array_filter($old));

        return $request->expectsJson() ? response()->json($this->state($event)) : back()->with('done', __('urus.saved'));
    }

    /**
     * Simpan kad bersama rupanya. Rupa dibaca semula di bawah kunci, supaya pilihan orang lain pada masa yang sama tidak hilang.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $changes
     * @return list<string|null> Fail lama yang tidak lagi dipakai
     */
    private function dress(Request $request, Event $event, array $values, array $changes): array
    {
        $kept = [];
        $folder = "kad/$event->id";

        foreach ([...self::LOOKS, 'gallery'] as $which) {
            if ($request->hasFile("{$which}_file")) {
                $kept[$which] = $request->file("{$which}_file")->store($folder, 'local');
            }
        }

        $tone = isset($kept['back']) ? CardLook::tone($request->file('back_file')) : null;

        return DB::transaction(function () use ($request, $event, $values, $changes, $kept, $tone) {
            $now = Event::query()->lockForUpdate()->findOrFail($event->id);
            $event->forceFill($now->only(['look', 'look_files']))->syncOriginalAttributes(['look', 'look_files']);
            $files = $now->look_files ?? [];
            $old = [];

            foreach (self::LOOKS as $which) {
                if (isset($kept[$which]) || $request->boolean("{$which}_remove")) {
                    $old[] = $files[$which] ?? null;
                    $files[$which] = $kept[$which] ?? null;
                }
            }

            if (isset($kept['back']) || $request->boolean('back_remove')) {
                $files['back_tone'] = $tone;
            }

            $gallery = collect($files['gallery'] ?? []);

            if ($order = array_filter((array) $request->input('gallery_order'), is_string(...))) {
                // Gambar yang ditambah oleh orang lain sementara itu diletakkan di hujung, tidak dibuang.
                $gallery = $gallery->sortBy(fn (string $path, int $i) => ($at = array_search(CardLook::id($path), $order, true)) === false ? 1000 + $i : $at)->values();
            }

            if (is_string($gone = $request->input('gallery_remove'))) {
                [$out, $gallery] = $gallery->partition(fn (string $path) => CardLook::id($path) === $gone);
                $old = [...$old, ...$out];
            }

            if (isset($kept['gallery'])) {
                $gallery->count() < CardLook::PHOTOS ? $gallery->push($kept['gallery']) : $old[] = $kept['gallery'];
            }

            $files['gallery'] = $gallery->values()->all();
            $event->update([...$values, 'look' => CardLook::merge($now->look, $changes), 'look_files' => array_filter($files) ?: null]);

            return $old;
        });
    }

    /**
     * Sembunyikan satu ucapan daripada kad dan skrin dewan, atau tunjukkannya semula.
     */
    public function wish(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'hide' => ['required', 'boolean']]);
        $event->rsvps()->whereNotNull('wish')->findOrFail($data['id'])->forceFill(['wish_hidden_at' => $data['hide'] ? now() : null])->save();

        return response()->json(['hidden' => (bool) $data['hide']]);
    }

    /**
     * Apa yang diperlukan oleh Studio selepas setiap simpanan.
     *
     * @return array<string, mixed>
     */
    private function state(Event $event): array
    {
        $design = $this->invitation->design($event);
        $drawn = $design ? CardLook::draw($event, $design, $this->catalog) : null;

        return [
            'fixed' => $this->fixed($event),
            'has' => ['photo' => $event->photo !== null, 'gift_qr' => $event->gift_qr !== null, 'back' => ! empty($event->look_files['back']), 'seal' => ! empty($event->look_files['seal'])],
            'gallery' => CardLook::gallery($event),
            'hijri' => CardLook::hijri($event->localStart(), CardLook::all($event)['hijri_shift']),
            ...$drawn ? Arr::only($drawn, ['palette', 'colours', 'clear', 'legible', 'fix', 'seal_photo']) : [],
        ];
    }

    public function preview(Request $request, Event $event, CardPageController $page): Response
    {
        return $page->preview($event, $request->boolean('closed'));
    }

    /**
     * Dengar lagu sebelum memilihnya. Lagu yang tidak diterbitkan hanya boleh didengar jika ia sudah dipakai.
     */
    public function song(Request $request, Song $song): BinaryFileResponse
    {
        abort_unless(Song::query()->available()->whereKey($song->id)->exists()
            || $request->user('customer')->events()->where('song_id', $song->id)->exists()
            || $request->user('customer')->helping()->where('role', 'all')->whereRelation('event', 'song_id', $song->id)->exists(), 404);

        return CardPageController::audio($song);
    }

    /**
     * Jika rekaan yang dibeli sudah dipadam daripada katalog, pelanggan boleh memilih yang lain.
     */
    protected function fixed(Event $event): bool
    {
        return $event->cardFixed() && $this->invitation->design($event);
    }

    protected function ceiling(Event $event): ?int
    {
        return $event->cardCeiling();
    }

    /**
     * Alamat yang dipakai oleh Studio. Panel admin memakai Studio yang sama dengan alamatnya sendiri.
     *
     * @return array{save: string, wish: string, place: string, preview: string}
     */
    protected function urls(Event $event): array
    {
        return array_map(fn (string $name) => lroute($name, ['event' => $event]), ['save' => 'urus.kad', 'wish' => 'urus.kad.ucapan', 'place' => 'urus.kad.tempat', 'preview' => 'urus.pratonton']);
    }

    protected function songUrl(Event $event, Song $song): string
    {
        return lroute('lagu', ['song' => $song]);
    }

    private function songs(Event $event)
    {
        return Song::query()->where(fn ($songs) => $songs->available()->orWhere('id', $event->song_id));
    }
}
