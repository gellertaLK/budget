<?php

namespace App\Reports;

use App\Enums\CategoryType;
use App\Enums\ThresholdScope;
use App\Models\SpendingThreshold;
use App\Models\User;
use Carbon\CarbonImmutable;

final class ThresholdStatus
{
    /**
     * The user's thresholds with what they spent in the month, counting only what the user may see.
     * A threshold whose category is no longer an expense shows spent 0 and is_expense false.
     *
     * @return list<array{id: int, category_id: int, category_name: string, scope: 'household'|'mine', amount_huf_minor: int, spent_huf_minor: int, is_expense: bool}>
     */
    public static function for(User $user, CarbonImmutable $month, MonthlySpending $spending): array
    {
        $thresholds = $user->thresholds()->with('category')->get()
            ->sortBy(fn (SpendingThreshold $t) => [$t->category->sort, $t->category_id, $t->scope->value])
            ->values();

        if ($thresholds->isEmpty()) {
            return [];
        }

        $key = $month->format('Y-m');
        $household = $spending->byMainCategory($user, $month, $month)[$key] ?? [];
        $mine = $thresholds->contains(fn (SpendingThreshold $t) => $t->scope === ThresholdScope::Mine)
            ? ($spending->byMainCategory($user, $month, $month, $user->id)[$key] ?? [])
            : [];

        return $thresholds->map(function (SpendingThreshold $t) use ($household, $mine): array {
            $isExpense = $t->category->type === CategoryType::Expense;
            $source = $t->scope === ThresholdScope::Mine ? $mine : $household;

            return [
                'id' => $t->id,
                'category_id' => $t->category_id,
                'category_name' => $t->category->name,
                'scope' => $t->scope === ThresholdScope::Mine ? 'mine' : 'household',
                'amount_huf_minor' => $t->amount_huf_minor,
                'spent_huf_minor' => $isExpense ? ($source[$t->category_id] ?? 0) : 0,
                'is_expense' => $isExpense,
            ];
        })->values()->all();
    }
}
