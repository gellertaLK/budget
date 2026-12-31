<?php

namespace App\Statements\Cib;

use App\Banking\BankTransactionData;
use App\Banking\TransactionIngestor;
use App\Banking\TransferDetector;
use App\Categorization\Categorizer;
use App\Categorization\CounterpartyKey;
use App\Categorization\TextFold;
use App\Enums\TransactionSource;
use App\Models\Account;
use App\Reports\ThresholdChecker;
use App\Statements\IngestLock;
use App\Statements\PdfText;
use App\Statements\StatementException;
use App\Statements\StatementFileReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Loads CIB monthly statements into an account, only for the time before the bank sync's first item (the cutoff).
 * An item on or after the cutoff is never imported; it is compared with the bank's items instead. An item in the
 * 5 days before the cutoff is skipped when the bank already has one of the same amount within ±3 days. The preview
 * and the import plan the files the same way; the import re-reads them and trusts nothing from the preview.
 *
 * @phpstan-type BankRow array{id: int, booked_on: string, amount_minor: int, name: string, key: ?string, description: string}
 * @phpstan-type Counts array{toImport: int, fromBank: int, alreadyLoaded: int, compared: int, matched: int, sameKey: int, sameText: int}
 * @phpstan-type Parsed array{statement: CibStatement, items: list<BankTransactionData>}
 */
final class CibStatementImport
{
    private const int WINDOW_DAYS = 5;

    private const int PAIR_DAYS = 3;

    private const string OTHER_ACCOUNT = 'Ez a kivonat nem ehhez a számlához tartozik.';

    public function __construct(
        private readonly PdfText $pdf,
        private readonly CibStatementParser $parser,
        private readonly CibItemMapper $mapper,
        private readonly TransactionIngestor $ingestor,
        private readonly TransferDetector $transfers,
        private readonly Categorizer $categorizer,
    ) {}

    /**
     * @param  list<string>  $paths
     * @return list<StatementFileReport>
     */
    public function preview(Account $account, array $paths): array
    {
        return $this->plan($account, $paths)['reports'];
    }

    /**
     * @param  list<string>  $paths
     * @return int imported count
     */
    public function import(Account $account, array $paths): int
    {
        $lock = IngestLock::forImport();

        if ($lock === null) {
            throw new StatementException('Épp banki lekérés fut, próbáld újra pár perc múlva.');
        }

        try {
            ['reports' => $reports, 'items' => $items] = $this->plan($account, $paths);

            foreach ($reports as $report) {
                if ($report->error !== null) {
                    throw new StatementException('Javítsd vagy vedd ki a hibás fájlt.');
                }
            }

            $imported = $this->ingestor->ingest($account, $items, CarbonImmutable::now('UTC'), TransactionSource::File);

            // Always, so a retry after a failed run still finishes the work.
            $this->transfers->run();
            $this->categorizer->run();

        } finally {
            $lock->release();
        }

        app(ThresholdChecker::class)->run();

        return $imported;
    }

    /**
     * @param  list<string>  $paths
     * @return array{reports: list<StatementFileReport>, items: list<BankTransactionData>}
     */
    private function plan(Account $account, array $paths): array
    {
        $iban = $this->iban($account->iban);
        /** @var array<int, Parsed> $parsed */
        $parsed = [];
        /** @var array<int, string> $errors */
        $errors = [];

        foreach ($paths as $index => $path) {
            try {
                $statement = $this->parser->parse($this->pdf->words($path));

                if ($iban === '' || $this->iban($statement->iban) !== $iban) {
                    throw new StatementException(self::OTHER_ACCOUNT);
                }

                $parsed[$index] = [
                    'statement' => $statement,
                    'items' => array_map($this->mapper->toBankData(...), $statement->items),
                ];
            } catch (StatementException $e) {
                $errors[$index] = $e->getMessage();
            }
        }

        $cutoff = $this->cutoff($account);
        $rows = $cutoff === null ? [] : $this->bankRows($account, $parsed);
        $loaded = $this->loadedKeys($account, $parsed);

        /** @var array<int, Counts> $counts */
        $counts = [];
        /** @var array<string, true> $seen dedup keys already counted in this request */
        $seen = [];
        /** @var array<int, true> $paired bank row ids */
        $paired = [];
        $importable = [];

        // Pass 1: on or after the cutoff nothing is imported; each item is compared with the bank's items.
        foreach ($parsed as $index => $file) {
            $c = ['toImport' => 0, 'fromBank' => 0, 'alreadyLoaded' => 0, 'compared' => 0, 'matched' => 0, 'sameKey' => 0, 'sameText' => 0];

            foreach ($file['statement']->items as $position => $printed) {
                $item = $file['items'][$position];
                $bookedOn = $printed->bookedOn;
                if ($cutoff === null || $bookedOn < $cutoff) {
                    continue;
                }

                $key = $this->dedupKey($item);
                if (isset($seen[$key])) {
                    $c['alreadyLoaded']++;

                    continue;
                }
                $seen[$key] = true;

                $c['fromBank']++;
                $c['compared']++;

                $row = $this->sameDayPair($printed, $item, $rows, $paired);
                if ($row === null) {
                    continue;
                }

                $paired[$row['id']] = true;
                $c['matched']++;
                if ($this->sameKey($item, $row)) {
                    $c['sameKey']++;
                }
                if ($this->sameText($item, $row)) {
                    $c['sameText']++;
                }
            }

            $counts[$index] = $c;
        }

        // Pass 2: before the cutoff an item is imported unless it is already loaded or the bank has it near the cutoff.
        foreach ($parsed as $index => $file) {
            $c = $counts[$index];

            foreach ($file['statement']->items as $position => $printed) {
                $item = $file['items'][$position];
                $bookedOn = $printed->bookedOn;
                if ($cutoff !== null && $bookedOn >= $cutoff) {
                    continue;
                }

                $key = $this->dedupKey($item);
                if (isset($seen[$key]) || isset($loaded[$key])) {
                    $c['alreadyLoaded']++;

                    continue;
                }
                $seen[$key] = true;

                if ($cutoff !== null && $this->daysBetween($bookedOn, $cutoff) <= self::WINDOW_DAYS) {
                    $row = $this->nearbyPair($printed, $rows, $paired);
                    if ($row !== null) {
                        $paired[$row['id']] = true;
                        $c['fromBank']++;

                        continue;
                    }
                }

                $c['toImport']++;
                $importable[] = $item;
            }

            $counts[$index] = $c;
        }

        $reports = [];
        foreach (array_keys($paths) as $index) {
            if (isset($errors[$index])) {
                $reports[] = StatementFileReport::failed($index, $errors[$index]);

                continue;
            }

            $statement = $parsed[$index]['statement'];
            $c = $counts[$index];
            $reports[] = new StatementFileReport(
                $index, null, $statement->periodFrom, $statement->periodTo, count($statement->items),
                $c['toImport'], $c['fromBank'], $c['alreadyLoaded'], $c['compared'], $c['matched'], $c['sameKey'], $c['sameText'],
            );
        }

        return ['reports' => $reports, 'items' => $importable];
    }

    private function iban(?string $iban): string
    {
        return strtoupper(preg_replace('/\s+/', '', $iban ?? '') ?? '');
    }

    /** The day of the account's first bank-sync item (Y-m-d), or null when the sync has none yet. */
    private function cutoff(Account $account): ?string
    {
        $first = DB::table('transactions')
            ->where('account_id', $account->id)
            ->where('source', TransactionSource::Bank->value)
            ->min('booked_on');

        return $first === null ? null : CarbonImmutable::parse((string) $first)->toDateString();
    }

    /**
     * The account's bank-sync items that an item of the files could pair with.
     *
     * @param  array<int, Parsed>  $parsed
     * @return list<BankRow>
     */
    private function bankRows(Account $account, array $parsed): array
    {
        $dates = [];
        foreach ($parsed as $file) {
            foreach ($file['statement']->items as $printed) {
                $dates[] = $printed->bookedOn;
            }
        }

        if ($dates === []) {
            return [];
        }

        $from = CarbonImmutable::parse(min($dates))->subDays(self::PAIR_DAYS)->toDateString();
        $to = CarbonImmutable::parse(max($dates))->addDays(self::PAIR_DAYS)->toDateString();

        return array_values(DB::table('transactions')
            ->where('account_id', $account->id)
            ->where('source', TransactionSource::Bank->value)
            ->whereBetween('booked_on', [$from, $to])
            ->orderBy('id')
            ->get(['id', 'booked_on', 'amount_minor', 'counterparty_name', 'counterparty_key', 'description'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'booked_on' => CarbonImmutable::parse((string) $row->booked_on)->toDateString(),
                'amount_minor' => (int) $row->amount_minor,
                'name' => (string) $row->counterparty_name,
                'key' => $row->counterparty_key === null ? null : (string) $row->counterparty_key,
                'description' => (string) $row->description,
            ])
            ->all());
    }

    /**
     * The dedup keys of the files' items that the account already has.
     *
     * @param  array<int, Parsed>  $parsed
     * @return array<string, true>
     */
    private function loadedKeys(Account $account, array $parsed): array
    {
        $keys = [];
        foreach ($parsed as $file) {
            foreach ($file['items'] as $item) {
                $keys[] = $this->dedupKey($item);
            }
        }

        if ($keys === []) {
            return [];
        }

        $loaded = [];
        foreach (array_chunk(array_values(array_unique($keys)), 1000) as $chunk) {
            foreach (DB::table('transactions')->where('account_id', $account->id)->whereIn('dedup_key', $chunk)->pluck('dedup_key') as $key) {
                $loaded[(string) $key] = true;
            }
        }

        return $loaded;
    }

    /** The key TransactionIngestor stores for the item. */
    private function dedupKey(BankTransactionData $item): string
    {
        return 'ref:'.$item->entryReference;
    }

    /**
     * An unpaired bank item of the same day and amount; one with the same text, then the same key, wins.
     *
     * @param  list<BankRow>  $rows
     * @param  array<int, true>  $paired
     * @return ?BankRow
     */
    private function sameDayPair(CibStatementItem $printed, BankTransactionData $item, array $rows, array $paired): ?array
    {
        $candidates = array_values(array_filter($rows, fn (array $row): bool => ! isset($paired[$row['id']])
            && $row['booked_on'] === $printed->bookedOn
            && $row['amount_minor'] === $printed->amountMinor));

        foreach ($candidates as $row) {
            if ($this->sameText($item, $row)) {
                return $row;
            }
        }

        foreach ($candidates as $row) {
            if ($this->sameKey($item, $row)) {
                return $row;
            }
        }

        return $candidates[0] ?? null;
    }

    /**
     * The nearest unpaired bank item of the same amount within ±3 days.
     *
     * @param  list<BankRow>  $rows
     * @param  array<int, true>  $paired
     * @return ?BankRow
     */
    private function nearbyPair(CibStatementItem $printed, array $rows, array $paired): ?array
    {
        $best = null;
        $bestDays = PHP_INT_MAX;

        foreach ($rows as $row) {
            if (isset($paired[$row['id']]) || $row['amount_minor'] !== $printed->amountMinor) {
                continue;
            }

            $days = $this->daysBetween($printed->bookedOn, $row['booked_on']);
            if ($days <= self::PAIR_DAYS && $days < $bestDays) {
                $best = $row;
                $bestDays = $days;
            }
        }

        return $best;
    }

    /** @param BankRow $row */
    private function sameKey(BankTransactionData $item, array $row): bool
    {
        return CounterpartyKey::from($item->counterpartyName, $item->description) === $row['key'];
    }

    /** @param BankRow $row */
    private function sameText(BankTransactionData $item, array $row): bool
    {
        return TextFold::fold($item->counterpartyName) === TextFold::fold($row['name'])
            && TextFold::fold($item->description) === TextFold::fold($row['description']);
    }

    private function daysBetween(string $a, string $b): int
    {
        return (int) abs(CarbonImmutable::parse($a)->diffInDays(CarbonImmutable::parse($b)));
    }
}
