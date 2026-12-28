<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Number;

class Receipt extends Notification
{
    public function __construct(private readonly Order $order) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;
        $with = ['name' => $notifiable->name, 'site' => config('site.name'), 'number' => $order->number, 'event' => $order->event->name];

        return (new MailMessage)
            ->subject(__('receipt.subject', $with))
            ->greeting(__('receipt.greeting', $with))
            ->line(__('receipt.line', $with))
            ->lines($order->items->map(fn (OrderItem $item) => $item->label(app()->getLocale()).': '.self::money($item->price)))
            ->lineIf($order->discount > 0, __('receipt.discount').': -'.self::money($order->discount))
            ->lineIf($order->promo_discount > 0, __('promo.line', ['code' => $order->promo_code]).': -'.self::money($order->promo_discount))
            ->line('**'.__('receipt.total').': '.self::money($order->total).'**')
            ->action(__('receipt.open'), $order->url())
            ->lineIf(filled(config('site.company')), implode(', ', array_filter([config('site.company'), config('site.ssm'), config('site.address')])))
            ->salutation(config('site.name'));
    }

    public static function money(int $sen): string
    {
        return 'RM'.Number::format($sen / 100, $sen % 100 ? 2 : 0, locale: 'en');
    }
}
