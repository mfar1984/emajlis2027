<?php

namespace App\Notifications;

use App\Models\EventHelper;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Jemputan untuk mengurus majlis bersama. Pautan yang sama boleh dihantar sendiri oleh pemilik.
 */
class HelperInvite extends Notification
{
    /**
     * @return array<int, string>
     */
    public function via(EventHelper $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(EventHelper $notifiable): MailMessage
    {
        $with = ['name' => $notifiable->name, 'owner' => $notifiable->event->customer->name, 'event' => $notifiable->event->name];

        return (new MailMessage)
            ->subject(__('bantu.mail.subject', $with))
            ->greeting(__('akaun.mail.greeting', $with))
            ->line(__('bantu.mail.line', $with))
            ->action(__('bantu.mail.action'), $notifiable->url())
            ->line(__('akaun.mail.days', ['n' => EventHelper::DAYS]))
            ->salutation(config('site.name'));
    }
}
