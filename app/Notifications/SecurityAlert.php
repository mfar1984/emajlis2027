<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Amaran kepada Administrator: kunci diubah, sambungan gagal, kunci lama atau serangan. Teksnya dalam admin.mail.alerts.
 */
class SecurityAlert extends Notification
{
    /**
     * @param  array<string, string|int>  $values
     */
    public function __construct(private readonly string $kind, private readonly array $values, private readonly string $path) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = "admin.mail.alerts.$this->kind";
        $with = ['site' => config('site.name'), 'time' => now(config('admin.timezone'))->format('d/m/Y H:i'), ...$this->values];

        if (isset($with['service'])) {
            $with['service'] = __("admin.integrations.tabs.{$with['service']}");
        }

        return (new MailMessage)
            ->subject(__("$key.subject", $with))
            ->greeting(__('admin.mail.greeting', ['name' => $notifiable->name]))
            ->line(__("$key.line", $with))
            ->line(__("$key.do", $with))
            ->action(__('admin.mail.alerts.open'), rtrim(route('admin.overview'), '/').$this->path)
            ->salutation(config('site.name'));
    }
}
