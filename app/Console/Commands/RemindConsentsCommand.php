<?php

namespace App\Console\Commands;

use App\Enums\ConnectionStatus;
use App\Models\BankConnection;
use App\Notifications\ConsentExpiringSoon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('budget:remind-consents')]
#[Description('Remind the owners of bank connections whose consent is about to expire')]
class RemindConsentsCommand extends Command
{
    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $sent = 0;

        $connections = BankConnection::query()
            ->with('user')
            ->where('status', ConnectionStatus::Active)
            ->whereNotNull('valid_until')
            ->orderBy('id')
            ->get();

        foreach ($connections as $connection) {
            $days = $connection->daysLeft($now);

            if ($days === null || $days < 0 || $days > 10) {
                continue;
            }

            $due3 = $days <= 3 && $connection->reminded_3_at === null;
            $due10 = $connection->reminded_10_at === null;

            if (! $due3 && ! $due10) {
                continue;
            }

            // Marked before sending and regardless of delivery: a broken push must not repeat daily.
            $connection->update([
                'reminded_10_at' => $connection->reminded_10_at ?? $now,
                'reminded_3_at' => $due3 ? $now : $connection->reminded_3_at,
            ]);

            // When both marks are due the 3-day message covers the 10-day one.
            try {
                $connection->user->notify(new ConsentExpiringSoon($connection, $days));
                $sent++;
            } catch (Throwable $e) {
                Log::warning('Consent reminder failed.', [
                    'connection_id' => $connection->id,
                    'error' => class_basename($e),
                ]);
            }
        }

        $this->info("{$sent} emlékeztető");

        return self::SUCCESS;
    }
}
