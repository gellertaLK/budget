<?php

namespace App\Http\Controllers;

use App\Categorization\RuleMatch;
use App\Categorization\RuleMatches;
use App\Enums\CategorizedBy;
use App\Http\Requests\HideRequest;
use App\Models\Account;
use App\Models\CategorizationRule;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Reports\PartKind;
use App\Reports\ThresholdChecker;
use App\Support\CategoryTree;
use App\Support\Money;
use App\Support\RuleRow;
use App\Support\TransactionFilters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    private const string DISPLAY_TIME_ZONE = 'Europe/Budapest';

    private const int MONTHS_SHOWN = 13;

    private const string ALL_MONTHS = 'all';

    public function index(Request $request, RuleMatches $ruleMatches): Response
    {
        /** @var User $user */
        $user = $request->user();

        $monthStart = $request->query('month') === self::ALL_MONTHS ? null : $this->month($request->query('month'));
        $accountFilter = $this->accountFilter($request->query('account'), $user);
        $accountId = $accountFilter?->id;
        $accountPublicId = $accountFilter?->public_id;
        $filters = TransactionFilters::fromRequest($request, $user);

        $rule = $user->is_admin ? $this->ruleFilter($request->query('rule')) : null;
        /** @var array<int, RuleMatch> $matches */
        $matches = $rule === null ? [] : $ruleMatches->for($rule);

        $inScope = fn (Builder $query) => $query
            ->when($rule !== null, fn (Builder $q) => $matches === []
                ? $q->whereRaw('false')
                : $q->whereIn('id', array_keys($matches)))
            ->when($monthStart !== null, fn (Builder $q) => $q->whereBetween(
                'booked_on',
                [$monthStart->toDateString(), $monthStart->endOfMonth()->toDateString()],
            ))
            ->when($accountId !== null, fn (Builder $q) => $q->where('account_id', $accountId))
            ->when($filters->hidden, fn (Builder $q) => $filters->applyHidden($q));

        $transactions = Transaction::query()
            ->visibleTo($user)
            ->withVisibleAmount($user)
            ->withSum('parts as parts_total_huf_minor', 'amount_huf_minor')
            ->tap($inScope)
            ->when($filters->hasPartFilter(), fn (Builder $q) => $q->whereHas(
                'parts',
                fn (Builder $parts) => $parts->visibleTo($user)->tap($filters->applyToParts(...)),
            ))
            ->with([
                'account:id,name,user_id',
                'parts' => fn ($parts) => $parts->visibleTo($user)->orderBy('sort')->orderBy('id'),
                'parts.category:id,name',
            ])
            ->orderByDesc('booked_on')
            ->orderByDesc('id')
            ->paginate(100)
            ->withQueryString();

        return Inertia::render('transactions/index', [
            'month' => $monthStart?->format('Y-m') ?? self::ALL_MONTHS,
            'months' => $this->months($monthStart),
            'account' => $accountPublicId,
            'filters' => [
                'category' => $filters->category === null ? '' : (string) $filters->category,
                'beneficiary' => $filters->beneficiary === null ? '' : (string) $filters->beneficiary,
                'hidden' => $filters->hidden,
                'rule' => $rule === null ? '' : (string) $rule->id,
                'type' => $filters->type === null ? '' : $filters->type->value,
            ],
            'rule_filter' => $rule === null ? null : [
                'rule' => RuleRow::from($rule->load(['category:id,name', 'account:id,name', 'beneficiaryUser:id,name'])),
                'total' => count($matches),
                'counts' => collect($matches)->countBy(fn (RuleMatch $match) => $match->status->value)->all(),
            ],
            'accounts' => Account::query()
                ->visibleTo($user)
                ->with('user:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (Account $account) => [
                    'public_id' => $account->public_id,
                    'name' => $account->name,
                    'owner_name' => $account->user->name,
                ])
                ->values(),
            'categories' => CategoryTree::options(),
            // Everyone, inactive too: a part may still name an inactive beneficiary. Two-person household, names are not secret.
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'is_active'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'is_active' => $u->is_active])->values(),
            'transactions' => $this->rows($transactions, $user, $rule === null ? null : $matches),
            'totals' => [
                'spending_huf_minor' => $this->spending($user, $inScope, $filters),
                'income_huf_minor' => $this->income($user, $inScope, $filters),
            ],
        ]);
    }

    public function hide(HideRequest $request, Transaction $transaction): RedirectResponse
    {
        $transaction->parts()->update(['is_hidden' => $request->boolean('hidden')]);

        // A hand decision must outlive the next automatic run: a hiding rule would hide it again.
        $transaction->parts()
            ->whereIn('categorized_by', [CategorizedBy::Rule, CategorizedBy::Learned])
            ->update(['categorized_by' => CategorizedBy::Manual]);

        app(ThresholdChecker::class)->run();

        return back();
    }

    /** Any valid Y-m, else the current Budapest month. */
    private function month(mixed $value): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/', $value) === 1) {
            return CarbonImmutable::createFromFormat('!Y-m', $value, self::DISPLAY_TIME_ZONE)->startOfMonth();
        }

        return CarbonImmutable::now(self::DISPLAY_TIME_ZONE)->startOfMonth();
    }

    /** An account the user may see, by its public id, else 404 (the same answer for a hidden, a missing and a malformed one). */
    private function accountFilter(mixed $value, User $user): ?Account
    {
        if ($value === null || $value === '') {
            return null;
        }

        // A non-uuid string must never reach the uuid column: Postgres would raise an error instead of a 404.
        abort_unless(is_string($value) && Str::isUuid($value), 404);

        return Account::query()->visibleTo($user)->where('public_id', $value)->firstOrFail();
    }

    /** @return list<string> the last 13 months, newest first, plus the selected one when it is older */
    private function months(?CarbonImmutable $selected): array
    {
        $current = CarbonImmutable::now(self::DISPLAY_TIME_ZONE)->startOfMonth();
        $months = [];

        for ($i = 0; $i < self::MONTHS_SHOWN; $i++) {
            $months[] = $current->subMonthsNoOverflow($i)->format('Y-m');
        }

        if ($selected !== null && ! in_array($selected->format('Y-m'), $months, true)) {
            $months[] = $selected->format('Y-m');
        }

        return $months;
    }

    /** Positive number: the net spending over the visible parts (the matching ones, under a part filter) in scope. */
    private function spending(User $user, \Closure $inScope, TransactionFilters $filters): int
    {
        return -$this->kindTotal(PartKind::Expense, $user, $inScope, $filters);
    }

    /** The income over the visible parts in scope: income categories and uncategorized credits, refunds and transfers left out. */
    private function income(User $user, \Closure $inScope, TransactionFilters $filters): int
    {
        return $this->kindTotal(PartKind::Income, $user, $inScope, $filters);
    }

    private function kindTotal(PartKind $kind, User $user, \Closure $inScope, TransactionFilters $filters): int
    {
        return (int) TransactionPart::query()
            ->visibleTo($user)
            ->whereHas('transaction', $inScope)
            ->tap($filters->applyToParts(...))
            ->tap($kind->apply(...))
            ->sum('amount_huf_minor');
    }

    /**
     * @param  LengthAwarePaginator<int, Transaction>  $transactions
     * @param  array<int, RuleMatch>|null  $matches  set only while the rule filter is on
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function rows(LengthAwarePaginator $transactions, User $user, ?array $matches = null): LengthAwarePaginator
    {
        return $transactions->through(function (Transaction $tx) use ($user, $matches) {
            $visible = (int) $tx->visible_amount_huf_minor;
            /** @var array<string, mixed> $row */
            $row = [
                // Never the sequential id: it would let the member count the gaps left by hidden rows.
                'public_id' => $tx->public_id,
                'booked_on' => $tx->booked_on->toDateString(),
                'account_name' => $tx->account->name,
                'counterparty_name' => $tx->counterparty_name,
                'description' => $tx->description,
                'amount_huf_minor' => $visible,
                'currency' => $tx->currency,
                'amount_minor' => $user->is_admin ? $tx->amount_minor : $this->memberAmount($tx, $visible),
                'note' => $tx->note,
                // Lets the editor resolve "aki fizette"; a user id is fine for the member.
                'account_owner_id' => $tx->account->user_id,
                // Display order, no part id and no sort: gaps in either would reveal hidden parts to the member.
                'parts' => $tx->parts->map(fn (TransactionPart $part) => $this->partRow($part, $user))->all(),
            ];

            if ($user->is_admin) {
                $row['is_hidden'] = $tx->parts->isNotEmpty() && $tx->parts->every(fn (TransactionPart $part) => $part->is_hidden);
                $row['hideable'] = $tx->account->user_id === $user->id;
            }

            if ($matches !== null && isset($matches[$tx->id])) {
                $row['rule_match'] = [
                    'status' => $matches[$tx->id]->status->value,
                    'other_rule_id' => $matches[$tx->id]->otherRuleId,
                ];
            }

            return $row;
        });
    }

    /** The admin's rule filter: digits only, an existing rule, else 404. Empty means no filter. */
    private function ruleFilter(mixed $value): ?CategorizationRule
    {
        if ($value === null || $value === '') {
            return null;
        }

        abort_unless(is_string($value) && ctype_digit($value) && strlen($value) <= 18, 404);

        return CategorizationRule::query()->findOrFail((int) $value);
    }

    /** @return array<string, mixed> */
    private function partRow(TransactionPart $part, User $user): array
    {
        $row = [
            'amount_huf_minor' => $part->amount_huf_minor,
            'category_id' => $part->category_id,
            'category_name' => $part->category?->name,
            'beneficiary_user_id' => $part->beneficiary_user_id,
            'auto' => in_array($part->categorized_by, [CategorizedBy::Rule, CategorizedBy::Learned], true),
        ];

        if ($user->is_admin) {
            $row['is_hidden'] = $part->is_hidden;
        }

        return $row;
    }

    /** The member's share of the original amount: the visible fraction of the HUF parts. */
    private function memberAmount(Transaction $tx, int $visible): int
    {
        if ($tx->currency === 'HUF') {
            return $visible;
        }

        $total = (int) $tx->parts_total_huf_minor;

        if ($total === 0) {
            return $visible === $total ? $tx->amount_minor : 0;
        }

        /** @var numeric-string $scaled */
        $scaled = bcdiv(bcmul((string) $tx->amount_minor, (string) $visible, 0), (string) $total, 6);

        return (int) Money::roundHalfAwayFromZero($scaled);
    }
}
