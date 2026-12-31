<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\User;
use App\Reports\Coverage;
use App\Reports\MonthlySpending;
use App\Reports\ThresholdStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    private const string DISPLAY_TIME_ZONE = 'Europe/Budapest';

    private const array COMPARES = ['prev', 'year', 'avg'];

    private const int AVG_MONTHS = 12;

    private const int AVG_MIN_MONTHS = 3;

    public function __invoke(Request $request, MonthlySpending $spending, Coverage $coverage): Response
    {
        /** @var User $user */
        $user = $request->user();

        $current = CarbonImmutable::now(self::DISPLAY_TIME_ZONE)->startOfMonth();
        $earliest = $coverage->earliestMonth($user);
        $earliest = $earliest === null ? $current : CarbonImmutable::createFromFormat('!Y-m', $earliest->format('Y-m'), self::DISPLAY_TIME_ZONE);
        $month = $this->month($request->query('month'), $current);
        if ($month->lt($earliest)) {
            $month = $earliest;
        }

        $compare = in_array($request->query('compare'), self::COMPARES, true) ? (string) $request->query('compare') : 'prev';

        // The comparison months that count: complete ones only.
        $candidates = match ($compare) {
            'prev' => [$month->subMonthNoOverflow()],
            'year' => [$month->subYearNoOverflow()],
            'avg' => array_map(fn (int $i) => $month->subMonthsNoOverflow($i), range(1, self::AVG_MONTHS)),
        };
        $baseMonths = array_values(array_filter($candidates, fn (CarbonImmutable $m) => $coverage->isComplete($user, $m)));
        $available = $compare === 'avg' ? count($baseMonths) >= self::AVG_MIN_MONTHS : $baseMonths !== [];

        $byMonth = $spending->byMainCategory($user, $candidates[array_key_last($candidates)], $month);
        $spent = $byMonth[$month->format('Y-m')] ?? [];

        $baseline = [];
        foreach ($baseMonths as $m) {
            foreach ($byMonth[$m->format('Y-m')] ?? [] as $id => $amount) {
                $baseline[$id] = ($baseline[$id] ?? 0) + $amount;
            }
        }
        if ($compare === 'avg' && $baseMonths !== []) {
            $baseline = array_map(fn (int $sum) => (int) round($sum / count($baseMonths), 0, PHP_ROUND_HALF_UP), $baseline);
        }

        $thresholds = [];
        foreach (ThresholdStatus::for($user, $month, $spending) as $t) {
            if ($t['is_expense']) {
                $thresholds[$t['category_id']][] = ['scope' => $t['scope'], 'amount' => $t['amount_huf_minor'], 'spent' => $t['spent_huf_minor']];
            }
        }

        $ids = array_keys($spent + ($available ? $baseline : []));
        $names = Category::query()->whereIn('id', $ids)->pluck('name', 'id');

        $categories = [];
        foreach ($ids as $id) {
            $categories[] = [
                'id' => $id,
                'name' => $id === 0 ? 'Besorolatlan' : (string) $names[$id],
                'spent' => $spent[$id] ?? 0,
                'baseline' => $available ? ($baseline[$id] ?? 0) : null,
                'thresholds' => $thresholds[$id] ?? [],
            ];
        }
        usort($categories, fn (array $a, array $b) => [$b['spent'], $a['name']] <=> [$a['spent'], $b['name']]);

        return Inertia::render('overview', [
            'month' => $month->format('Y-m'),
            'prev_month' => $month->gt($earliest) ? $month->subMonthNoOverflow()->format('Y-m') : null,
            'next_month' => $month->lt($current) ? $month->addMonthNoOverflow()->format('Y-m') : null,
            'compare' => $compare,
            'is_complete' => $coverage->isComplete($user, $month),
            'is_current' => $month->equalTo($current),
            'totals' => $spending->totals($user, $month),
            'baseline' => ['available' => $available, 'months' => count($baseMonths)],
            'categories' => $categories,
            'warning_percent' => $user->threshold_warning_percent,
        ]);
    }

    /** Any valid Y-m up to the current month, else the current month. */
    private function month(mixed $value, CarbonImmutable $current): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/', $value) === 1) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $value, self::DISPLAY_TIME_ZONE);

            if ($month !== null && $month->lte($current)) {
                return $month;
            }
        }

        return $current;
    }
}
