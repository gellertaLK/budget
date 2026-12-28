<?php

namespace App\Banking;

use App\Enums\TransactionSource;
use App\Models\Account;
use App\Models\Transaction;
use App\Rates\ExchangeRates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turns booked bank items into transactions, each with one full-amount part. Idempotent per account
 * through the (account_id, dedup_key) unique key. Never hides anything.
 */
final class TransactionIngestor
{
    public function __construct(private readonly ExchangeRates $rates) {}

    /**
     * @param  list<BankTransactionData>  $items
     * @return int the number of new transactions
     */
    public function ingest(Account $account, array $items, CarbonImmutable $importedAt): int
    {
        $importedAt = $importedAt->utc();
        $visibleAt = Transaction::memberVisibleAt($account, $importedAt);
        $stamp = $importedAt->format('Y-m-d H:i:sP');

        // Everything that can fail (dates, amounts, rate lookup) is computed before the first insert.
        $rows = [];
        $skipped = 0;
        $hashCounts = [];
        $rateCache = [];

        foreach ($items as $item) {
            $bookedOn = $item->transactionDate ?? $item->bookingDate ?? $item->valueDate;
            if ($bookedOn === null) {
                $skipped++;

                continue;
            }

            $minor = $this->toMinor($item->amount);
            $amountMinor = $item->isDebit ? $this->negate($minor) : $minor;
            $iban = $item->counterpartyIban === null ? null : strtoupper(preg_replace('/\s+/', '', $item->counterpartyIban));

            if ($item->entryReference !== null && $item->entryReference !== '') {
                $dedupKey = 'ref:'.$item->entryReference;
            } else {
                $hash = sha1(implode('|', [
                    $bookedOn, $amountMinor, $item->currency, $item->counterpartyName ?? '', $iban ?? '', $item->description,
                ]));
                $n = $hashCounts[$hash] ?? 0;
                $hashCounts[$hash] = $n + 1;
                $dedupKey = "h:{$hash}:{$n}";
            }

            /** @var numeric-string $rate */
            $rate = $rateCache[$item->currency.'|'.$bookedOn] ??= $this->rates->hufPerUnit($item->currency, CarbonImmutable::parse($bookedOn));

            $rows[] = [
                'account_id' => $account->id,
                'booked_on' => $bookedOn,
                'amount_minor' => (int) $amountMinor,
                'currency' => $item->currency,
                'amount_huf_minor' => (int) $this->roundHalfAwayFromZero(bcmul($amountMinor, $rate, 6)),
                'counterparty_name' => $item->counterpartyName,
                'counterparty_iban' => $iban,
                'description' => $item->description,
                'merchant_category_code' => $item->merchantCategoryCode,
                'entry_reference' => $item->entryReference,
                'dedup_key' => $dedupKey,
                'source' => TransactionSource::Bank->value,
                'imported_at' => $stamp,
                'visible_to_member_at' => $visibleAt->utc()->format('Y-m-d H:i:sP'),
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ];
        }

        if ($skipped > 0) {
            Log::warning('Bank items without a date were skipped.', ['account_id' => $account->id, 'skipped' => $skipped]);
        }

        return DB::transaction(function () use ($account, $rows, $stamp): int {
            $new = 0;

            foreach ($rows as $row) {
                if (DB::table('transactions')->insertOrIgnore($row) === 0) {
                    continue;
                }

                $id = DB::table('transactions')
                    ->where('account_id', $account->id)
                    ->where('dedup_key', $row['dedup_key'])
                    ->value('id');

                DB::table('transaction_parts')->insert([
                    'transaction_id' => $id,
                    'amount_huf_minor' => $row['amount_huf_minor'],
                    'category_id' => null,
                    'is_hidden' => false,
                    'sort' => 0,
                    'created_at' => $stamp,
                    'updated_at' => $stamp,
                ]);
                $new++;
            }

            return $new;
        });
    }

    /**
     * Decimal string in major units to integer minor units (2 decimals), as a string.
     *
     * @return numeric-string
     */
    private function toMinor(string $amount): string
    {
        /** @var numeric-string $amount */
        return $this->roundHalfAwayFromZero(bcmul($amount, '100', 6));
    }

    /**
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private function negate(string $value): string
    {
        return $value === '0' ? '0' : bcmul($value, '-1', 0);
    }

    /**
     * Rounds a decimal string to an integer string, halves away from zero.
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private function roundHalfAwayFromZero(string $value): string
    {
        $rounded = str_starts_with($value, '-')
            ? bcsub($value, '0.5', 6)
            : bcadd($value, '0.5', 6);

        $integer = bcadd($rounded, '0', 0);

        return $integer === '-0' ? '0' : $integer;
    }
}
