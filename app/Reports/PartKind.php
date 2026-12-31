<?php

namespace App\Reports;

use App\Enums\CategoryType;
use App\Models\TransactionPart;
use Illuminate\Database\Eloquent\Builder;

/** What a part counts as in the reports. An uncategorized part is an expense when it is a debit and income when it is a credit. */
enum PartKind: string
{
    case Expense = 'expense';
    case Income = 'income';
    case Transfer = 'transfer';

    public static function tryFromQuery(mixed $value): ?self
    {
        return is_string($value) ? self::tryFrom($value) : null;
    }

    /** @param  Builder<TransactionPart>  $parts */
    public function apply(Builder $parts): void
    {
        $type = match ($this) {
            self::Expense => CategoryType::Expense,
            self::Income => CategoryType::Income,
            self::Transfer => CategoryType::Transfer,
        };

        $parts->where(function (Builder $q) use ($type) {
            $q->whereHas('category', fn (Builder $c) => $c->where('type', $type));

            $sign = match ($this) {
                self::Expense => '<',
                self::Income => '>',
                self::Transfer => null,
            };

            if ($sign !== null) {
                $q->orWhere(fn (Builder $q) => $q
                    ->whereNull($q->qualifyColumn('category_id'))
                    ->where($q->qualifyColumn('amount_huf_minor'), $sign, 0));
            }
        });
    }
}
