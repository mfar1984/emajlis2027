<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\CardPageController;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Song;
use App\Support\CardCatalog;
use App\Support\EventForm;
use App\Support\Invitation;
use App\Support\People;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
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

    private const FILES = ['photo', 'gift_qr'];

    public function __construct(private readonly CardCatalog $catalog, private readonly Invitation $invitation) {}

    public function edit(Event $event): View
    {
        $ceiling = $event->cardCeiling();
        $current = $this->invitation->design($event);
        $fixed = $this->fixed($event);
        $cards = $fixed ? collect() : $this->catalog->all();

        return view('customer.edit', [
            'event' => $event,
            'fixed' => $fixed,
            // Kad semasa sentiasa ada, walaupun ia sudah tidak dijual.
            'cards' => ($current ? $cards->union([$current['slug'] => $current]) : $cards)->sortByDesc(fn (array $card) => $card['slug'] === $event->card),
            'fits' => fn (array $card) => $card['slug'] === $event->card || $ceiling === null || $ceiling >= $card['price'] * 100,
            'songs' => $this->songs($event)->with('category')->orderBy('title')->get(),
            'summary' => $this->summary($event),
        ]);
    }

    public function update(Request $request, Event $event): JsonResponse|RedirectResponse
    {
        $fixed = $this->fixed($event);

        // Halaman yang dibuka sebelum bayaran, atau sebelum staf menukar rekaan, masih menghantar kad lama. Ia hanya ralat jika pelanggan mengubahnya.
        if ($fixed && $request->has('changed') && ! in_array('card', (array) $request->input('changed'), true)) {
            $request->request->remove('card');
        }

        $data = $request->validate([
            'card' => [$fixed ? 'nullable' : 'required', 'string', function (string $field, mixed $value, callable $fail) use ($event, $fixed) {
                if ($fixed) {
                    return $value === $event->card ?: $fail(__('urus.error.card.fixed'));
                }

                $card = $this->catalog->find($value);
                $ceiling = $event->cardCeiling();

                if ($value !== $event->card && (! $card || ($ceiling !== null && $ceiling < $card['price'] * 100))) {
                    $fail(__('urus.error.card'));
                }
            }],
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::in(array_keys($this->catalog->occasions()))],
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
        ], [
            'name' => __('tempah.error.name'), 'type' => __('tempah.error.type'), 'date' => __('urus.error.date'), 'time' => __('tempah.error.time'), 'ends' => __('tempah.error.time'),
            'gift_account' => __('urus.error.account'), 'photo' => __('urus.error.image'), 'gift_qr' => __('urus.error.image'),
            'hosts.max' => __('urus.error.long'), 'venue.max' => __('urus.error.long'), 'address.max' => __('urus.error.long'), 'gift_bank.max' => __('urus.error.long'), 'gift_name.max' => __('urus.error.long'),
            'programme.max' => __('urus.error.programme'), 'programme.*.time' => __('tempah.error.time'), 'programme.*.what' => __('urus.error.long'),
        ]);

        $values = collect($data)->except(['date', 'time', 'programme', 'changed', ...self::FILES])->all();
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

        $event->update($values);
        Storage::disk('local')->delete(array_filter($old));

        return $request->expectsJson()
            ? response()->json(['summary' => $this->summary($event), 'photo' => $event->photo !== null, 'gift_qr' => $event->gift_qr !== null, 'fixed' => $this->fixed($event)])
            : back()->with('done', __('urus.saved'));
    }

    public function preview(Event $event, CardPageController $page): Response
    {
        return $page->preview($event);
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
    private function fixed(Event $event): bool
    {
        return $event->cardFixed() && $this->invitation->design($event);
    }

    private function songs(Event $event)
    {
        return Song::query()->where(fn ($songs) => $songs->available()->orWhere('id', $event->song_id));
    }

    /**
     * Ringkasan di bawah tajuk setiap bahagian editor.
     *
     * @return array<string, string>
     */
    private function summary(Event $event): array
    {
        $card = $this->invitation->design($event);
        $at = $event->localStart()?->locale(app()->getLocale());

        return [
            'design' => $card ? $this->catalog->name($card) : __('urus.none'),
            'names' => implode(', ', [$event->name, __("occasions.$event->type")]),
            'when' => implode(', ', array_filter([$at?->isoFormat('LL') ?? __('majlis.no.date'), $event->venue])),
            'programme' => $event->programme ? trans_choice('urus.programme.count', count($event->programme)) : __('urus.none'),
            'song' => $event->song?->title ?? __('urus.song.none'),
            'show' => __('urus.show.count', ['n' => count(array_filter(self::SWITCHES, fn (string $switch) => $event->$switch)), 'all' => count(self::SWITCHES)]),
        ];
    }
}
