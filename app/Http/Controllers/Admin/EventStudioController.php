<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\CardPageController;
use App\Http\Controllers\Customer\CardController;
use App\Models\Event;
use App\Models\Song;
use App\Support\Audit;
use App\Support\CardLook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Studio kad pelanggan, dibuka oleh staf. Had pembelian tidak terpakai di sini, dan setiap perubahan masuk ke dalam log.
 */
class EventStudioController extends CardController
{
    protected const FRAME = 'customer.staf';

    /** Medan yang direkodkan dengan nilai lama dan baharu. */
    private const LOGGED = ['card', 'name', 'type', 'hosts', 'locale', 'starts_at', 'ends', 'venue', 'address', 'pin', 'song_id', 'programme', 'rsvp_on', 'wishes_on', 'map_on', 'count_on', 'gift_on', 'gift_bank', 'gift_name', 'gift_account'];

    public function update(Request $request, Event $event): JsonResponse|RedirectResponse
    {
        $before = $this->read($event);
        $response = parent::update($request, $event);
        $event->refresh();

        if ($changes = Audit::diff($before, $this->read($event))) {
            Audit::activity('event_updated', $event->name, $changes);
        }

        return $response;
    }

    public function wish(Request $request, Event $event): JsonResponse
    {
        $response = parent::wish($request, $event);
        $wish = $event->rsvps()->findOrFail($request->integer('id'));
        Audit::activity('event_updated', $event->name, [['field' => 'wish_shown', 'old' => $wish->name, 'new' => ! $request->boolean('hide')]]);

        return $response;
    }

    /**
     * Dengar lagu sebelum memilihnya, walaupun staf ini tidak boleh membuka halaman Music.
     */
    public function listen(Event $event, Song $song): BinaryFileResponse
    {
        abort_unless($song->id === $event->song_id || Song::query()->available()->whereKey($song->id)->exists(), 404);

        return CardPageController::audio($song);
    }

    protected function fixed(Event $event): bool
    {
        return false;
    }

    protected function ceiling(Event $event): ?int
    {
        return null;
    }

    protected function urls(Event $event): array
    {
        // Alamat tanpa domain, kerana domain panel boleh berbeza daripada laman awam.
        return array_map(fn (string $name) => route("admin.events.$name", $event, false), ['save' => 'studio', 'wish' => 'wish', 'place' => 'place', 'preview' => 'preview']);
    }

    protected function songUrl(Event $event, Song $song): string
    {
        return route('admin.events.song', [$event, $song], false);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(Event $event): array
    {
        $files = $event->look_files ?? [];

        return [
            ...$event->only(self::LOGGED),
            'starts_at' => $event->localStart()?->format('Y-m-d H:i'),
            'programme' => implode(', ', array_map(fn (array $row) => "$row[time] $row[what]", $event->programme ?? [])),
            'photo' => (bool) $event->photo,
            'gift_qr' => (bool) $event->gift_qr,
            'look' => collect(CardLook::merge($event->look, []))->map(fn (mixed $value, string $name) => $name.': '.(is_bool($value) ? ($value ? 'on' : 'off') : $value))->implode(', ') ?: null,
            'look_files' => implode(', ', array_filter([isset($files['back']) ? 'background' : null, isset($files['seal']) ? 'button' : null, ($photos = count($files['gallery'] ?? [])) ? "gallery $photos" : null])) ?: null,
        ];
    }
}
