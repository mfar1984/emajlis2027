<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mel ujian dari halaman Integrations, dengan rupa yang sama seperti e-mel pelanggan.
 */
class TestEmail extends Notification
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $with = ['site' => config('site.name')];

        return (new MailMessage)
            ->mailer('smtp')
            ->subject(__('admin.mail.test.subject', $with))
            ->greeting(__('admin.mail.test.greeting'))
            ->line(__('admin.mail.test.line', $with))
            ->line(__('admin.mail.test.details', ['host' => config('mail.mailers.smtp.host'), 'from' => config('mail.from.address'), 'time' => now(config('admin.timezone'))->format('d/m/Y H:i')]))
            ->salutation(config('site.name'));
    }
}
