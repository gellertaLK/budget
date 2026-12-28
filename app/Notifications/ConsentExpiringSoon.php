<?php

namespace App\Notifications;

use App\Models\BankConnection;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** Names only the bank: no account, amount or error detail goes into a push. */
class ConsentExpiringSoon extends Notification
{
    public function __construct(public readonly BankConnection $connection, public readonly int $days) {}

    /** @return array<int, class-string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Budget')
            ->body($this->days === 0
                ? "{$this->connection->aspsp_name}: a hozzáférés ma lejár. Kösd be újra a Bankok oldalon."
                : "{$this->connection->aspsp_name}: a hozzáférés {$this->days} nap múlva lejár. Kösd be újra a Bankok oldalon.")
            ->data(['url' => '/banks']);
    }
}
