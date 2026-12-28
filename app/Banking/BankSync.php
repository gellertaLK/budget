<?php

namespace App\Banking;

use App\Enums\ConnectionStatus;
use App\Models\Account;
use App\Models\BankConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulls booked transactions for one connection. Accounts sync independently; exceptions never escape.
 */
final class BankSync
{
    private const OVERLAP_DAYS = 7;

    private const FIRST_SYNC_DAYS = 365;

    public function __construct(
        private readonly EnableBankingClient $client,
        private readonly TransactionIngestor $ingestor,
    ) {}

    /** @return int the number of new transactions */
    public function syncConnection(BankConnection $connection, CarbonImmutable $now): int
    {
        $today = $now->setTimezone('Europe/Budapest')->startOfDay();
        $new = 0;
        $firstError = null;

        $accounts = $connection->accounts()
            ->where('is_tracked', true)
            ->whereNotNull('provider_uid')
            ->orderBy('id')
            ->get();

        foreach ($accounts as $account) {
            try {
                $new += $this->syncAccount($account, $today, $now);
            } catch (EnableBankingException $e) {
                if ($e->isSessionGone()) {
                    $connection->update(['status' => ConnectionStatus::Expired]);
                    $this->logFailure($connection, $account, $e->errorCode);

                    return $new;
                }
                $firstError ??= $e->errorCode ?? class_basename($e);
                $this->logFailure($connection, $account, $e->errorCode ?? class_basename($e));
            } catch (Throwable $e) {
                $firstError ??= class_basename($e);
                $this->logFailure($connection, $account, class_basename($e));
            }
        }

        if ($firstError !== null) {
            $connection->update([
                'consecutive_failures' => $connection->consecutive_failures + 1,
                'last_error' => mb_substr($firstError, 0, 64),
            ]);
        } else {
            $connection->update([
                'consecutive_failures' => 0,
                'last_error' => null,
                'last_synced_at' => $now,
            ]);
        }

        return $new;
    }

    private function syncAccount(Account $account, CarbonImmutable $today, CarbonImmutable $now): int
    {
        $firstSync = $account->last_synced_on === null;
        $from = $firstSync
            ? $today->subDays(self::FIRST_SYNC_DAYS)
            : CarbonImmutable::parse($account->last_synced_on->toDateString(), 'Europe/Budapest')->subDays(self::OVERLAP_DAYS);

        $items = $this->client->bookedTransactions((string) $account->provider_uid, $from);
        $new = $this->ingestor->ingest($account, $items, $now);

        $account->last_synced_on = Carbon::parse($today->toDateString());
        if ($firstSync) {
            $dates = [];
            foreach ($items as $item) {
                $date = $item->transactionDate ?? $item->bookingDate ?? $item->valueDate;
                if ($date !== null) {
                    $dates[] = $date;
                }
            }
            $account->history_cutoff_on = Carbon::parse($dates === [] ? $today->toDateString() : min($dates));
        }
        $account->save();

        return $new;
    }

    private function logFailure(BankConnection $connection, Account $account, ?string $code): void
    {
        Log::warning('Bank sync failed.', [
            'connection_id' => $connection->id,
            'account_id' => $account->id,
            'error' => $code,
        ]);
    }
}
