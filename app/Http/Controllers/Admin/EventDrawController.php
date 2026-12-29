<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Customer\DrawController;
use App\Models\Event;
use App\Models\Media;
use App\Support\Audit;

/**
 * Cabutan bertuah yang dimulakan oleh staf bagi pihak pelanggan. Setiap cabutan masuk ke dalam log.
 */
class EventDrawController extends DrawController
{
    protected const FRAME = 'customer.staf';

    protected function changed(Event $event, array $before, array $after): void
    {
        // Bilangan sahaja, kerana log disimpan lebih lama daripada nama tetamu.
        if ($before !== $after) {
            Audit::activity('event_updated', $event->name, [['field' => 'lucky_draws', 'old' => count($before), 'new' => count($after)]]);
        }
    }

    protected function url(Event $event): string
    {
        return route('admin.events.draw', $event, false);
    }

    protected function back(Event $event): string
    {
        return route('admin.events.show', [$event, 'tab' => 'details'], false);
    }

    /** Gambar tetamu hanya untuk staf yang dibenarkan melihatnya. */
    protected function photo(Event $event, Media $media): ?string
    {
        return request()->user('staff')->allows('special.photos') ? route('admin.events.media', [$event, $media], false).'?thumb=1' : null;
    }
}
