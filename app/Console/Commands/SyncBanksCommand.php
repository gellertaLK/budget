<?php

namespace App\Console\Commands;

use App\Banking\BankSync;
use App\Banking\NewTransactionsNotifier;
use App\Banking\TransferDetector;
use App\Categorization\Categorizer;
use App\Enums\ConnectionStatus;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Reports\ThresholdChecker;
use App\Statements\IngestLock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('budget:sync {--connection= : Only this connection id}')]
#[Description('Fetch the booked transactions of the active bank connections')]
class SyncBanksCommand extends Command
{
    public function handle(BankSync $sync, TransferDetector $transfers, Categorizer $categorizer, NewTransactionsNotifier $notifier): int
    {
        // The whole run holds the ingest lock, which a statement import also takes: no file item lands in between.
        return IngestLock::forSync()->block(IngestLock::SECONDS, fn (): int => $this->sync($sync, $transfers, $categorizer, $notifier));
    }

    private function sync(BankSync $sync, TransferDetector $transfers, Categorizer $categorizer, NewTransactionsNotifier $notifier): int
    {
        // Inside the ingest lock only the sync inserts transactions, so ids above this are the new ones.
        $afterId = (int) Transaction::query()->max('id');

        $query = BankConnection::query()->orderBy('id');
        $id = $this->option('connection');

        if ($id !== null && $id !== '') {
            $query->whereKey((int) $id);
        }

        $connections = 0;
        $new = 0;
        $failures = 0;

        foreach ($query->get() as $connection) {
            if ($connection->status !== ConnectionStatus::Active) {
                if ($id !== null && $id !== '') {
                    $this->line("A(z) {$connection->id}. kapcsolat nem aktív, kihagyva.");
                }

                continue;
            }

            $failuresBefore = $connection->consecutive_failures;
            $new += $sync->syncConnection($connection, CarbonImmutable::now('UTC'));
            $connections++;

            if ($connection->refresh()->status === ConnectionStatus::Active && $connection->consecutive_failures > $failuresBefore) {
                $failures++;
            }
        }

        $this->info("{$connections} kapcsolat, {$new} új tétel, {$failures} hiba");

        $detected = $transfers->run();
        $this->info("{$detected} átvezetés");

        $categorized = $categorizer->run();
        $this->info("{$categorized} tétel besorolva");

        $notified = $notifier->notify($afterId);
        $this->info("{$notified} értesítés az új tételekről");

        $thresholds = app(ThresholdChecker::class)->run();
        $this->info("{$thresholds} értesítés a küszöbökről");

        return self::SUCCESS;
    }
}
