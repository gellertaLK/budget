<?php

namespace App\Reports;

use App\Models\ThresholdNotification;
use App\Models\User;
use App\Notifications\ThresholdReached;
use Carbon\CarbonImmutable;
use Throwable;

/** Sends the warning and exceeded pushes of the current Budapest month, each at most once per threshold. */
final class ThresholdChecker
{
    public function __construct(private readonly MonthlySpending $spending) {}

    /** Number of pushes sent. Never throws: a failure is reported and what went out so far is returned. */
    public function run(): int
    {
        $sent = 0;

        try {
            $month = CarbonImmutable::now('Europe/Budapest')->startOfMonth();

            $users = User::query()->where('is_active', true)->whereHas('thresholds')->orderBy('id')->get();

            foreach ($users as $user) {
                $sent += $this->check($user, $month);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $sent;
    }

    private function check(User $user, CarbonImmutable $month): int
    {
        $key = $month->format('Y-m');
        $percent = $user->threshold_warning_percent;
        $sent = 0;

        foreach (ThresholdStatus::for($user, $month, $this->spending) as $row) {
            if (! $row['is_expense']) {
                continue;
            }

            $spent = $row['spent_huf_minor'];
            $limit = $row['amount_huf_minor'];
            $exceeded = $spent > $limit;
            $warning = ! $exceeded && $percent !== null && $spent * 100 >= $limit * $percent;

            if (! $exceeded && ! $warning) {
                continue;
            }

            // Exceeded also marks the warning as done, so no warning follows after a drop or a raised limit.
            if ($exceeded) {
                $this->record($row['id'], $key, 'warning');
            }

            $kind = $exceeded ? 'exceeded' : 'warning';

            // The unique index decides who sends: only the check that created the row pushes.
            if (! $this->record($row['id'], $key, $kind)) {
                continue;
            }

            $label = $row['category_name'].($row['scope'] === 'mine' ? ' (saját)' : '');

            try {
                $user->notify(new ThresholdReached($kind, $label, $spent, $limit, $exceeded ? 100 : (int) $percent, $key));
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }

    private function record(int $thresholdId, string $month, string $kind): bool
    {
        return ThresholdNotification::query()->insertOrIgnore([
            'spending_threshold_id' => $thresholdId,
            'month' => $month,
            'kind' => $kind,
            'created_at' => now(),
        ]) === 1;
    }
}
