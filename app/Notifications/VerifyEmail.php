<?php

namespace App\Notifications;

use App\Models\Customer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pautan untuk mengesahkan bahawa e-mel pelanggan ditaip dengan betul dan miliknya.
 */
class VerifyEmail extends Notification
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Customer $notifiable): MailMessage
    {
        $with = ['name' => $notifiable->name, 'site' => config('site.name')];

        return (new MailMessage)
            ->subject(__('sah.mail.subject', $with))
            ->greeting(__('akaun.mail.greeting', $with))
            ->line(__('sah.mail.line', $with))
            ->action(__('sah.mail.action'), $notifiable->verificationLink())
            ->line(__('sah.mail.expires', ['n' => Customer::VERIFY_DAYS]))
            ->line(__('sah.mail.ignore', $with))
            ->salutation(config('site.name'));
    }
}
