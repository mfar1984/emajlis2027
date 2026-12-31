<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\LuckyDraw;
use App\Models\Media;
use App\Support\Draws;
use App\Support\HallScreen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cabutan bertuah, dimulakan oleh tuan rumah dari telefonnya dan dimainkan di skrin dewan.
 */
class DrawController extends Controller
{
    /** Rangka halaman di sekelilingnya. */
    protected const FRAME = 'customer.dash';

    public function show(Request $request, Event $event): View|RedirectResponse|JsonResponse
    {
        if (! $event->hall_display || ! $event->plan) {
            return $request->expectsJson() ? abort(403) : redirect()->to($this->back($event));
        }

        return $request->expectsJson() ? response()->json($this->board($event))
            : view('customer.draw', ['event' => $event, 'frame' => static::FRAME, 'url' => $this->url($event), 'back' => $this->back($event), 'board' => $this->board($event)]);
    }

    public function act(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->hall_display && $event->plan, 403);
        $data = $request->validate([
            'do' => ['required', Rule::in(['pick', 'close', 'missed', 'reset'])],
            'prize' => ['nullable', 'string', 'max:60'],
            'id' => ['required_if:do,missed', 'integer'],
            'missed' => ['required_if:do,missed', 'boolean'],
        ]);

        // Selepas majlis, skrin sudah ditutup. Senarai pemenang masih boleh dilihat dan dikemas.
        abort_if($data['do'] === 'pick' && (! $event->starts_at || $event->screenOver()), 403);

        $before = $event->draws()->pluck('id')->all();

        match ($data['do']) {
            'pick' => Draws::pick($event, trim($data['prize'] ?? '') ?: null),
            'close' => Draws::close($event),
            'missed' => $event->draws()->whereKey($data['id'])->update(['missed' => (bool) $data['missed']]),
            'reset' => $event->draws()->delete(),
        };

        $this->changed($event, $before, $event->draws()->pluck('id')->all());

        return response()->json($this->board($event));
    }

    /**
     * @param  list<int>  $before  Cabutan sebelum tindakan ini
     * @param  list<int>  $after
     */
    protected function changed(Event $event, array $before, array $after): void {}

    protected function url(Event $event): string
    {
        return lroute('urus.skrin.cabut', ['event' => $event]);
    }

    protected function back(Event $event): string
    {
        return lroute('urus.skrin', ['event' => $event]);
    }

    protected function photo(Event $event, Media $media): ?string
    {
        return lroute('urus.album.fail', ['event' => $event, 'media' => $media]).'?small=1&v='.$media->turned();
    }

    /**
     * Pemenang yang masih berputar di skrin tidak dinamakan di sini, supaya kejutannya tidak bocor dari telefon tuan rumah.
     *
     * @return array{on: bool, left: int, wait: int, winners: list<array<string, mixed>>}
     */
    private function board(Event $event): array
    {
        $draws = $event->draws()->with('media')->latest('id')->get();
        $wait = $draws->isEmpty() ? 0 : Draws::wait($draws->first());

        return [
            'on' => HallScreen::isOn($event), 'left' => Draws::left($event), 'wait' => $wait,
            'winners' => $draws->skip($wait ? 1 : 0)->map(fn (LuckyDraw $draw) => [
                'id' => $draw->id, 'name' => $draw->guest, 'table' => $draw->table_label, 'prize' => $draw->prize, 'shown' => $draw->shown, 'missed' => $draw->missed,
                'src' => $draw->media ? $this->photo($event, $draw->media) : null,
                'time' => $draw->created_at->setTimezone(config('admin.timezone'))->format('H:i'),
            ])->values()->all(),
        ];
    }
}
