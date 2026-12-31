<?php

namespace App\Notifications;

use App\Support\Money;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** A spending threshold's warning or exceeded push; $kind is `warning` or `exceeded`, $month is Y-m. */
class ThresholdReached extends Notification
{
    public function __construct(
        public readonly string $kind,
        public readonly string $label,
        public readonly int $spent,
        public readonly int $limit,
        public readonly int $percent,
        public readonly string $month,
    ) {}

    /** @return array<int, class-string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $amounts = Money::formatHuf($this->spent).' / '.Money::formatHuf($this->limit);

        $body = $this->kind === 'exceeded'
            ? "{$this->label}: túllépted a havi célösszeget ({$amounts})"
            : "{$this->label}: a havi célösszeg {$this->percent}%-ánál jársz ({$amounts})";

        return (new WebPushMessage)
            ->title('Budget')
            ->body($body)
            ->data(['url' => "/?month={$this->month}"]);
    }
}
