<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** Carries only the count and a link: no partner, amount or description goes into a push. */
class NewTransactionsSynced extends Notification
{
    public function __construct(public readonly int $count) {}

    /** @return array<int, class-string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Budget')
            ->body("{$this->count} új tétel szinkronizálásra került")
            ->data(['url' => '/transactions?month=all']);
    }
}
