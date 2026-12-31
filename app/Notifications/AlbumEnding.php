<?php

namespace App\Notifications;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Amaran kepada tuan rumah sebelum gambar tetamunya dipadam.
 */
class AlbumEnding extends Notification
{
    public function __construct(private readonly Event $event, private readonly CarbonImmutable $until, private readonly bool $last) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = app()->getLocale();
        $end = $this->event->albumUntil();
        $with = [
            'name' => $notifiable->name, 'event' => $this->event->name, 'n' => $this->event->media()->count(),
            'end' => $end->locale($locale)->isoFormat('LL'), 'until' => $this->until->locale($locale)->isoFormat('LL'),
        ];

        return (new MailMessage)
            ->subject(__($this->last ? 'album.mail.last.subject' : 'album.mail.subject', $with))
            ->greeting(__('akaun.mail.greeting', $with))
            ->line(__($end->endOfDay()->isPast() ? 'album.mail.ended' : 'album.mail.ends', $with))
            ->line('**'.__('album.mail.until', $with).'**')
            ->line(__('album.mail.save'))
            ->action(__('album.mail.open'), rtrim(config('app.url'), '/').lroute('urus.album', ['event' => $this->event], $locale, false))
            ->line(__($this->event->camera_only ? 'album.mail.camera' : 'album.mail.stays'))
            ->salutation(config('site.name'));
    }
}
