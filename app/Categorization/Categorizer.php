<?php

namespace App\Categorization;

use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Enums\RuleBeneficiary;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Categorizes the single-part transactions whose part is uncategorized or was set automatically: by the first
 * matching rule (by `sort`), else by learning from the newest manual choice for the same partner key that the
 * account owner may see, else back to uncategorized. A hidden item (hidden part or hidden account) learns from
 * everything its owner may see; a visible item learns only from visible choices, so a hidden choice never shows up
 * on a visible item.
 *
 * Manual and transfer parts and split transactions are never written. `is_hidden` only ever becomes true, through a
 * hiding rule on an admin's account; a hiding rule does not exist for the member's accounts.
 */
final class Categorizer
{
    private const int CHUNK = 1000;

    private const array AUTOMATIC = [CategorizedBy::Rule->value, CategorizedBy::Learned->value];

    /**
     * @param  string|null  $counterpartyKey  only the transactions with this partner key; null means every candidate
     * @return int the number of parts changed
     */
    public function run(?string $counterpartyKey = null): int
    {
        return DB::transaction(function () use ($counterpartyKey): int {
            $rules = CategorizationRule::query()->with('category')->orderBy('sort')->orderBy('id')->get();
            /** @var array<int, array<int, array<string, array{category_id: int, expense: bool, beneficiary_user_id: int|null, owner_id: int}>>> $sources */
            $sources = [];
            /** @var array<string, array{changes: array<string, mixed>, ids: list<int>}> $writes */
            $writes = [];

            foreach ($this->candidates($counterpartyKey)->lazyById(self::CHUNK) as $transaction) {
                $part = $transaction->parts->first();

                if (! $part instanceof TransactionPart) {
                    continue;
                }

                $owner = $transaction->account->user;
                $hidden = (int) ($part->is_hidden || $transaction->account->is_hidden);
                $sources[$owner->id][$hidden] ??= $this->sources($owner, (bool) $hidden, $counterpartyKey);
                $source = $transaction->counterparty_key === null ? null : ($sources[$owner->id][$hidden][$transaction->counterparty_key] ?? null);

                $changes = $this->changes($part, $this->byRule($transaction, $owner, $rules)
                    ?? $this->byLearning($source, $owner)
                    ?? $this->uncategorized($part));

                if ($changes !== []) {
                    $group = serialize($changes);
                    $writes[$group] ??= ['changes' => $changes, 'ids' => []];
                    $writes[$group]['ids'][] = $part->id;
                }
            }

            $changed = 0;

            foreach ($writes as ['changes' => $changes, 'ids' => $ids]) {
                // The automatic check again, so a manual edit committed meanwhile is never overwritten.
                $changed += TransactionPart::query()->whereKey($ids)->where(fn (Builder $part) => $this->automatic($part))->update($changes);
            }

            return $changed;
        });
    }

    /**
     * Transactions with exactly one part, which is uncategorized or automatic. The parts are grouped in one pass.
     *
     * @return Builder<Transaction>
     */
    private function candidates(?string $counterpartyKey): Builder
    {
        $singleAutomaticPart = TransactionPart::query()
            ->select('transaction_id')
            ->groupBy('transaction_id')
            ->havingRaw('count(*) = 1')
            ->havingRaw('bool_and(categorized_by is null or categorized_by in (?, ?))', self::AUTOMATIC);

        return Transaction::query()
            ->whereIn('id', $singleAutomaticPart)
            ->when($counterpartyKey !== null, fn (Builder $query) => $query->where('counterparty_key', $counterpartyKey))
            ->with(['parts', 'account.user']);
    }

    /**
     * The newest manual choice per partner key that the owner may see, on single-part transactions only.
     * Newest is the latest `booked_on`, then the highest part id. One query per owner and visibility class: for a
     * visible item only visible choices count, for a hidden item every choice the owner may see.
     *
     * @return array<string, array{category_id: int, expense: bool, beneficiary_user_id: int|null, owner_id: int}>
     */
    private function sources(User $owner, bool $hidden, ?string $counterpartyKey): array
    {
        return TransactionPart::query()
            ->visibleTo($owner)
            ->join('transactions', 'transactions.id', '=', 'transaction_parts.transaction_id')
            ->join('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->join('categories', 'categories.id', '=', 'transaction_parts.category_id')
            ->where('transaction_parts.categorized_by', CategorizedBy::Manual->value)
            ->when(! $hidden, fn (Builder $query) => $query->where('transaction_parts.is_hidden', false)->where('accounts.is_hidden', false))
            ->whereNotNull('transactions.counterparty_key')
            ->when($counterpartyKey !== null, fn (Builder $query) => $query->where('transactions.counterparty_key', $counterpartyKey))
            ->whereNotExists(fn (QueryBuilder $siblings) => $siblings->selectRaw('1')
                ->from('transaction_parts as siblings')
                ->whereColumn('siblings.transaction_id', 'transaction_parts.transaction_id')
                ->whereColumn('siblings.id', '!=', 'transaction_parts.id'))
            ->selectRaw('distinct on (transactions.counterparty_key) transactions.counterparty_key')
            ->addSelect([
                'transaction_parts.category_id', 'categories.type as category_type',
                'transaction_parts.beneficiary_user_id', 'accounts.user_id as owner_id',
            ])
            ->orderBy('transactions.counterparty_key')
            ->orderByDesc('transactions.booked_on')
            ->orderByDesc('transaction_parts.id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->counterparty_key => [
                'category_id' => (int) $row->category_id,
                'expense' => $row->category_type === CategoryType::Expense->value,
                'beneficiary_user_id' => $row->beneficiary_user_id === null ? null : (int) $row->beneficiary_user_id,
                'owner_id' => (int) $row->owner_id,
            ]])
            ->all();
    }

    /**
     * @param  Collection<int, CategorizationRule>  $rules
     * @return array<string, mixed>|null
     */
    private function byRule(Transaction $transaction, User $owner, Collection $rules): ?array
    {
        $rule = $rules->first(fn (CategorizationRule $rule): bool => ($owner->is_admin || ! $rule->hides) && $rule->matches($transaction));

        if ($rule === null) {
            return null;
        }

        return [
            'category_id' => $rule->category_id,
            'beneficiary_user_id' => $this->ruleBeneficiary($rule, $rule->category, $owner),
            'categorized_by' => CategorizedBy::Rule->value,
        ] + ($rule->hides ? ['is_hidden' => true] : []);
    }

    /**
     * @param  array{category_id: int, expense: bool, beneficiary_user_id: int|null, owner_id: int}|null  $source
     * @return array<string, mixed>|null
     */
    private function byLearning(?array $source, User $owner): ?array
    {
        if ($source === null) {
            return null;
        }

        // Shared stays shared, the source's own payer becomes this payer, anyone else stays that person.
        $beneficiary = match (true) {
            ! $source['expense'], $source['beneficiary_user_id'] === null => null,
            $source['beneficiary_user_id'] === $source['owner_id'] => $owner->id,
            default => $source['beneficiary_user_id'],
        };

        return [
            'category_id' => $source['category_id'],
            'beneficiary_user_id' => $beneficiary,
            'categorized_by' => CategorizedBy::Learned->value,
        ];
    }

    /**
     * An automatic part that lost its match: the automation set its beneficiary, so it clears that too.
     *
     * @return array<string, mixed>
     */
    private function uncategorized(TransactionPart $part): array
    {
        return in_array($part->categorized_by?->value, self::AUTOMATIC, true)
            ? ['category_id' => null, 'beneficiary_user_id' => null, 'categorized_by' => null]
            : [];
    }

    private function ruleBeneficiary(CategorizationRule $rule, Category $category, User $owner): ?int
    {
        if ($category->type !== CategoryType::Expense) {
            return null;
        }

        return match ($rule->beneficiary) {
            RuleBeneficiary::Shared => null,
            RuleBeneficiary::Payer => $owner->id,
            RuleBeneficiary::User => $rule->beneficiary_user_id,
            null => $category->default_beneficiary === DefaultBeneficiary::Payer ? $owner->id : null,
        };
    }

    /**
     * The wanted values that differ from the part's current ones.
     *
     * @param  array<string, mixed>  $wanted
     * @return array<string, mixed>
     */
    private function changes(TransactionPart $part, array $wanted): array
    {
        $current = [
            'category_id' => $part->category_id,
            'beneficiary_user_id' => $part->beneficiary_user_id,
            'categorized_by' => $part->categorized_by?->value,
            'is_hidden' => $part->is_hidden,
        ];

        return array_filter($wanted, fn (mixed $value, string $column): bool => $current[$column] !== $value, ARRAY_FILTER_USE_BOTH);
    }

    /** @param Builder<TransactionPart> $part */
    private function automatic(Builder $part): void
    {
        $part->whereNull('categorized_by')->orWhereIn('categorized_by', self::AUTOMATIC);
    }
}
