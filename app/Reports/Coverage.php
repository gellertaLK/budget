<?php

namespace App\Reports;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;

/** From when on the tracked accounts are known, so a month is only trusted when every one of them already existed. */
final class Coverage
{
    private const string TIME_ZONE = 'Europe/Budapest';

    /** @return array<int, CarbonImmutable> account id => earliest booked_on */
    public function startOf(User $user): array
    {
        $starts = [];
        $rows = Transaction::query()
            ->whereIn('account_id', Account::query()->visibleTo($user)->where('is_tracked', true)->select('id'))
            ->groupBy('account_id')
            ->selectRaw('account_id, min(booked_on) as first_day')
            ->get();

        foreach ($rows as $row) {
            $starts[(int) $row->getAttribute('account_id')] = CarbonImmutable::parse((string) $row->getAttribute('first_day'));
        }

        return $starts;
    }

    public function isComplete(User $user, CarbonImmutable $month): bool
    {
        $first = $month->startOfMonth();

        if (! $first->lt(CarbonImmutable::now(self::TIME_ZONE)->startOfMonth()->setTimezone($first->getTimezone())->setTime(0, 0))) {
            return false;
        }

        $starts = $this->startOf($user);

        if ($starts === []) {
            return false;
        }

        foreach ($starts as $start) {
            if ($start->toDateString() > $first->toDateString()) {
                return false;
            }
        }

        return true;
    }

    public function earliestMonth(User $user): ?CarbonImmutable
    {
        $first = Transaction::query()->visibleTo($user)->min('booked_on');

        return $first === null ? null : CarbonImmutable::parse((string) $first)->startOfMonth();
    }
}
