<?php

namespace App\Reports;

use App\Models\TransactionPart;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class MonthlySpending
{
    /**
     * Expense (positive = spent) per month (Y-m) and main category id, 0 for uncategorized.
     * Whole calendar months from $from's month to $to's month; months without parts are absent.
     *
     * @return array<string, array<int, int>>
     */
    public function byMainCategory(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $beneficiaryUserId = null): array
    {
        $rows = TransactionPart::query()
            ->visibleTo($user)
            ->tap(PartKind::Expense->apply(...))
            ->when($beneficiaryUserId !== null, fn (Builder $q) => $q->where('transaction_parts.beneficiary_user_id', $beneficiaryUserId))
            ->join('transactions', 'transactions.id', '=', 'transaction_parts.transaction_id')
            ->leftJoin('categories', 'categories.id', '=', 'transaction_parts.category_id')
            ->whereBetween('transactions.booked_on', [
                $from->startOfMonth()->toDateString(),
                $to->endOfMonth()->toDateString(),
            ])
            ->groupByRaw("to_char(transactions.booked_on, 'YYYY-MM'), coalesce(categories.parent_id, categories.id, 0)")
            ->selectRaw("to_char(transactions.booked_on, 'YYYY-MM') as month")
            ->selectRaw('coalesce(categories.parent_id, categories.id, 0) as main_id')
            ->selectRaw('-sum(transaction_parts.amount_huf_minor)::bigint as spent')
            ->orderBy('month')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->getAttribute('month')][(int) $row->getAttribute('main_id')] = (int) $row->getAttribute('spent');
        }

        return $result;
    }

    /** @return array{expense: int, income: int} */
    public function totals(User $user, CarbonImmutable $month): array
    {
        $sum = fn (PartKind $kind): int => (int) TransactionPart::query()
            ->visibleTo($user)
            ->tap($kind->apply(...))
            ->whereHas('transaction', fn (Builder $t) => $t->whereBetween('booked_on', [
                $month->startOfMonth()->toDateString(),
                $month->endOfMonth()->toDateString(),
            ]))
            ->sum('amount_huf_minor');

        return ['expense' => -$sum(PartKind::Expense), 'income' => $sum(PartKind::Income)];
    }
}
