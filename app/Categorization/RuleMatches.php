<?php

namespace App\Categorization;

use App\Enums\CategorizedBy;
use App\Enums\RuleMatchStatus;
use App\Models\CategorizationRule;
use App\Models\Transaction;
use Illuminate\Support\Collection;

/**
 * Finds the items a rule matches and tells why each is categorized the way it is. It mirrors the Categorizer's
 * first-match-wins order (`sort`, then `id`; a hiding rule does not act on a member's account), so the status says
 * whether the rule really sets the item or something else does.
 */
final class RuleMatches
{
    /**
     * Every transaction in the database is covered: the caller is the admin, who sees everything.
     *
     * @return array<int, RuleMatch> keyed by transaction id, ascending
     */
    public function for(CategorizationRule $rule): array
    {
        $rules = CategorizationRule::query()->orderBy('sort')->orderBy('id')->get();
        $matches = [];

        $transactions = Transaction::query()
            ->with(['parts:id,transaction_id,categorized_by', 'account.user:id,is_admin'])
            ->lazyById(1000);

        foreach ($transactions as $transaction) {
            if (! $rule->matches($transaction)) {
                continue;
            }

            $matches[$transaction->id] = $this->classify($rule, $transaction, $rules);
        }

        return $matches;
    }

    /** @param Collection<int, CategorizationRule> $rules */
    private function classify(CategorizationRule $rule, Transaction $transaction, Collection $rules): RuleMatch
    {
        if ($transaction->parts->count() > 1) {
            return new RuleMatch(RuleMatchStatus::Split);
        }

        $categorizedBy = $transaction->parts->first()?->categorized_by;

        if ($categorizedBy === CategorizedBy::Transfer) {
            return new RuleMatch(RuleMatchStatus::Transfer);
        }

        if ($categorizedBy === CategorizedBy::Manual) {
            return new RuleMatch(RuleMatchStatus::Manual);
        }

        $isAdmin = (bool) $transaction->account->user->is_admin;
        $first = $rules
            ->takeUntil(fn (CategorizationRule $other): bool => $other->id === $rule->id)
            ->first(fn (CategorizationRule $other): bool => ($isAdmin || ! $other->hides) && $other->matches($transaction));

        if ($first !== null) {
            return new RuleMatch(RuleMatchStatus::OtherRule, $first->id);
        }

        return new RuleMatch($rule->hides && ! $isAdmin ? RuleMatchStatus::NoEffect : RuleMatchStatus::ThisRule);
    }
}
