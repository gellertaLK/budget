<?php

namespace App\Notifications;

use App\Models\BankConnection;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** Names only the bank: no account, amount or error detail goes into a push. */
class BankConnectionExpired extends Notification
{
    public function __construct(public readonly BankConnection $connection) {}

    /** @return array<int, class-string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Budget')
            ->body("{$this->connection->aspsp_name}: a hozzáférés lejárt, a lekérés szünetel. Kösd be újra.")
            ->data(['url' => '/banks']);
    }
}
