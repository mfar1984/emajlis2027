<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Pautan tempahan yang diminta melalui halaman semakan tempahan.
 */
class OrderLinks extends Notification
{
    /**
     * @param  Collection<int, Order>  $orders
     */
    public function __construct(public readonly Collection $orders) {}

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

        return (new MailMessage)
            ->subject(__('lookup.mail.subject', $with))
            ->greeting(__('akaun.mail.greeting', $with))
            ->line(__('lookup.mail.line'))
            ->lines($this->orders->map(fn (Order $order) => "[$order->number]({$order->url()}): {$order->event->name}"))
            ->line(__('lookup.mail.ignore'))
            ->salutation(config('site.name'));
    }
}
