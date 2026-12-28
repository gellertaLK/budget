<?php

namespace App\Banking;

use App\Enums\CategorizedBy;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Marks money moving between the household's own tracked accounts as a transfer (system category „Átvezetés”).
 *
 * First pairs a debit with the matching credit on another tracked account (same currency and amount, at most three
 * days apart, IBAN-consistent). Then marks the remaining legs that name a tracked household account by IBAN; such a
 * leg stays open (no peer) so a later run can still pair it with its mirror. Idempotent.
 *
 * A leg categorized automatically (by a rule or learning) still counts as unmarked, so a transfer found later
 * overrides it; manual parts are never touched, and `is_hidden` is never cleared.
 */
final class TransferDetector
{
    private const int MAX_DAY_GAP = 3;

    /**
     * @return int the number of parts newly marked as a transfer
     */
    public function run(): int
    {
        return DB::transaction(function (): int {
            /** @var array<int, Account> $accounts */
            $accounts = Account::query()->with('user')->where('is_tracked', true)->get()->keyBy('id')->all();

            if (count($accounts) < 2) {
                return 0;
            }

            $legs = Transaction::query()
                ->whereIn('account_id', array_keys($accounts))
                ->has('parts', '=', 1)
                ->whereHas('parts', fn ($part) => $part->where(function ($q): void {
                    $q->where(fn ($u) => $u->whereNull('category_id')->whereNull('categorized_by'))
                        ->orWhereIn('categorized_by', [
                            CategorizedBy::Rule->value, CategorizedBy::Learned->value, CategorizedBy::Transfer->value,
                        ]);
                }))
                ->with('parts')
                ->orderBy('id')
                ->get()
                ->filter(fn (Transaction $t): bool => $this->isUnmarked($t) || $this->isOpen($t))
                ->values();

            if ($legs->isEmpty()) {
                return 0;
            }

            $categoryId = null;
            $marked = 0;
            $paired = [];

            $mark = function (Transaction $leg, Account $other) use (&$categoryId, &$marked, $accounts): void {
                $part = $leg->parts->first();
                $changes = [];

                if ($this->isUnmarked($leg)) {
                    $categoryId ??= Category::system('transfer')->id;
                    $changes = [
                        'category_id' => $categoryId,
                        'categorized_by' => CategorizedBy::Transfer,
                        'beneficiary_user_id' => null,
                    ];
                    $marked++;
                }

                if ($other->is_hidden && $accounts[$leg->account_id]->user->is_admin && ! $part->is_hidden) {
                    $changes['is_hidden'] = true;
                }

                if ($changes !== []) {
                    $part->update($changes);
                }
            };

            // 1. Pair a debit with a credit.
            $candidates = [];
            foreach ($legs->where('amount_minor', '<', 0) as $debit) {
                foreach ($legs->where('amount_minor', '>', 0) as $credit) {
                    if ($this->pairs($debit, $credit, $accounts)) {
                        $candidates[] = [
                            abs($debit->booked_on->diffInDays($credit->booked_on)),
                            $debit,
                            $credit,
                        ];
                    }
                }
            }

            usort($candidates, fn (array $a, array $b): int => [$a[0], $a[1]->id, $a[2]->id] <=> [$b[0], $b[1]->id, $b[2]->id]);

            foreach ($candidates as [, $debit, $credit]) {
                if (isset($paired[$debit->id]) || isset($paired[$credit->id])) {
                    continue;
                }

                $paired[$debit->id] = $paired[$credit->id] = true;

                // Evaluate both marks before either leg changes state.
                $mark($debit, $accounts[$credit->account_id]);
                $mark($credit, $accounts[$debit->account_id]);

                Transaction::query()->whereKey($debit->id)->update(['transfer_peer_id' => $credit->id]);
                Transaction::query()->whereKey($credit->id)->update(['transfer_peer_id' => $debit->id]);
            }

            // 2. Mark the remaining unmarked legs that name a tracked household account.
            $byIban = [];
            foreach ($accounts as $account) {
                $iban = $this->normalise($account->iban);
                if ($iban !== null) {
                    $byIban[$iban] ??= $account;
                }
            }

            foreach ($legs as $leg) {
                if (isset($paired[$leg->id]) || ! $this->isUnmarked($leg)) {
                    continue;
                }

                $other = $byIban[$this->normalise($leg->counterparty_iban) ?? ''] ?? null;

                if ($other !== null && $other->id !== $leg->account_id) {
                    $mark($leg, $other);
                }
            }

            return $marked;
        });
    }

    /**
     * Called when an admin hides an account: hides the admin's own transfer legs on his OTHER accounts that point at
     * it, either through a paired peer or as an open leg naming its IBAN. Member legs are never touched, and
     * unhiding the account does not unhide anything (an automatic hide cannot be told from a manual one).
     *
     * @return int the number of parts newly hidden
     */
    public function hideLegsPointingAt(Account $account): int
    {
        $iban = $this->normalise($account->iban);

        return TransactionPart::query()
            ->where('is_hidden', false)
            ->whereHas('transaction', function (Builder $transaction) use ($account, $iban): void {
                $transaction
                    ->where('account_id', '!=', $account->id)
                    ->whereHas('account.user', fn (Builder $user) => $user->where('is_admin', true))
                    ->where(function (Builder $pointsAtIt) use ($account, $iban): void {
                        $pointsAtIt->whereHas('transferPeer', fn (Builder $peer) => $peer->where('account_id', $account->id));

                        if ($iban !== null) {
                            $pointsAtIt->orWhere(fn (Builder $open) => $open
                                ->whereNull('transfer_peer_id')
                                ->whereHas('parts', fn (Builder $p) => $p->where('categorized_by', CategorizedBy::Transfer->value))
                                ->whereRaw("upper(regexp_replace(counterparty_iban, '\\s', '', 'g')) = ?", [$iban]));
                        }
                    });
            })
            ->update(['is_hidden' => true]);
    }

    /**
     * @param  array<int, Account>  $accounts
     */
    private function pairs(Transaction $debit, Transaction $credit, array $accounts): bool
    {
        if ($debit->account_id === $credit->account_id
            || $debit->currency !== $credit->currency
            || $debit->amount_minor !== -$credit->amount_minor
            || abs($debit->booked_on->diffInDays($credit->booked_on)) > self::MAX_DAY_GAP
            || ! ($this->isUnmarked($debit) || $this->isUnmarked($credit))) {
            return false;
        }

        $debitNames = $this->normalise($debit->counterparty_iban);
        $creditNames = $this->normalise($credit->counterparty_iban);

        return ($debitNames === null || $debitNames === $this->normalise($accounts[$credit->account_id]->iban))
            && ($creditNames === null || $creditNames === $this->normalise($accounts[$debit->account_id]->iban));
    }

    /** Uncategorized, or categorized automatically (a rule or learning): a transfer overrides those. */
    private function isUnmarked(Transaction $transaction): bool
    {
        $part = $transaction->parts->first();

        return $part instanceof TransactionPart && (
            ($part->category_id === null && $part->categorized_by === null)
            || in_array($part->categorized_by, [CategorizedBy::Rule, CategorizedBy::Learned], true)
        );
    }

    private function isOpen(Transaction $transaction): bool
    {
        $part = $transaction->parts->first();

        return $part instanceof TransactionPart
            && $part->categorized_by === CategorizedBy::Transfer
            && $transaction->transfer_peer_id === null;
    }

    private function normalise(?string $iban): ?string
    {
        if ($iban === null) {
            return null;
        }

        $iban = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');

        return $iban === '' ? null : $iban;
    }
}
