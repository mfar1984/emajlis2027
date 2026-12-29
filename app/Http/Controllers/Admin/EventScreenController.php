<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Customer\ScreenController;
use App\Http\Controllers\Customer\ScreenDesignController;
use App\Http\Controllers\ScreenController as Screen;
use App\Models\Event;
use App\Models\Song;
use App\Support\Audit;
use App\Support\ScreenDecor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Latar dan logo skrin dewan pelanggan, disusun oleh staf. Setiap perubahan masuk ke dalam log.
 */
class EventScreenController extends ScreenDesignController
{
    protected const FRAME = 'customer.staf';

    public function update(Request $request, Event $event): JsonResponse
    {
        $before = $this->read($event);
        $response = parent::update($request, $event);

        if ($changes = Audit::diff($before, $this->read($event))) {
            Audit::activity('event_updated', $event->name, $changes);
        }

        return $response;
    }

    public function preview(Event $event, ScreenController $customer, Screen $screen): Response
    {
        return $customer->preview($event, $screen, route('admin.events.screen.file', [$event, ':id'], false), fn (Song $song) => route('admin.events.song', [$event, $song], false));
    }

    protected function back(Event $event): string
    {
        return route('admin.events.show', [$event, 'tab' => 'details'], false);
    }

    protected function urls(Event $event): array
    {
        // Alamat tanpa domain, kerana domain panel boleh berbeza daripada laman awam.
        return ['save' => route('admin.events.screen', $event, false), 'file' => route('admin.events.screen.file', [$event, ':id'], false), 'preview' => route('admin.events.screen.preview', $event, false)];
    }

    /**
     * @return array<string, string|null>
     */
    private function read(Event $event): array
    {
        $decor = ScreenDecor::of($event);

        return [
            'screen_back' => match ($decor['back']) {
                'colour' => $decor['colour'], 'photo' => "photo $decor[file], $decor[fade]%", default => null,
            },
            'screen_logos' => implode('; ', array_map(fn (array $logo) => round($logo['x']).'%, '.round($logo['y']).'%, '.round($logo['size']).($logo['plate'] ? ', white' : ''), $decor['logos'])) ?: null,
        ];
    }
}
