<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pautan untuk menetapkan kata laluan pelanggan, sama ada akaunnya baharu atau kata laluannya terlupa.
 */
class CustomerLink extends Notification
{
    public function __construct(private readonly string $url, private readonly int $hours) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $with = ['name' => $notifiable->name, 'site' => config('site.name')];
        $expires = $this->hours >= 48 ? __('akaun.mail.days', ['n' => intdiv($this->hours, 24)]) : __('akaun.mail.hours', ['n' => $this->hours]);

        return (new MailMessage)
            ->subject(__('akaun.mail.subject', $with))
            ->greeting(__('akaun.mail.greeting', $with))
            ->line(__('akaun.mail.line', $with))
            ->action(__('akaun.mail.action'), $this->url)
            ->line($expires)
            ->salutation(config('site.name'));
    }
}
