<?php

namespace App\Http\Controllers\Admin;

use App\Categorization\Categorizer;
use App\Categorization\TextFold;
use App\Enums\CategoryType;
use App\Enums\RuleBeneficiary;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RuleRequest;
use App\Models\Account;
use App\Models\CategorizationRule;
use App\Models\Transaction;
use App\Models\User;
use App\Reports\ThresholdChecker;
use App\Support\CategoryTree;
use App\Support\RuleRow;
use App\Support\SortOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RuleController extends Controller
{
    public function index(): Response
    {
        $rules = CategorizationRule::query()
            ->with(['category:id,name', 'account:id,name', 'beneficiaryUser:id,name'])
            ->orderBy('sort')->orderBy('id')->get();

        return Inertia::render('admin/rules/index', [
            'rules' => $rules->map(fn (CategorizationRule $rule) => RuleRow::from($rule))->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/rules/form', [
            'rule' => null,
            'prefill' => $this->prefill($request),
            ...$this->formOptions(),
        ]);
    }

    public function store(RuleRequest $request, Categorizer $categorizer): RedirectResponse
    {
        CategorizationRule::create([
            ...$request->ruleAttributes(),
            'sort' => ((int) CategorizationRule::query()->max('sort')) + SortOrder::STEP,
        ]);

        return $this->saved($categorizer);
    }

    public function edit(Request $request, CategorizationRule $rule): Response
    {
        return Inertia::render('admin/rules/form', [
            'rule' => [
                'id' => $rule->id,
                'field' => $rule->field->value,
                'operator' => $rule->operator->value,
                'pattern' => $rule->pattern,
                'account_id' => $rule->account_id,
                'direction' => $rule->direction?->value,
                'amount_min' => $this->forint($rule->amount_min_huf_minor),
                'amount_max' => $this->forint($rule->amount_max_huf_minor),
                'category_id' => $rule->category_id,
                'beneficiary' => $rule->beneficiary?->value,
                'beneficiary_user_id' => $rule->beneficiary_user_id,
                'hides' => $rule->hides,
            ],
            'prefill' => null,
            'back' => self::safeBack($request->query('back')),
            ...$this->formOptions(),
        ]);
    }

    public function update(RuleRequest $request, CategorizationRule $rule, Categorizer $categorizer): RedirectResponse
    {
        $rule->update($request->ruleAttributes());

        return $this->saved($categorizer, self::safeBack($request->input('back')));
    }

    public function destroy(CategorizationRule $rule, Categorizer $categorizer): RedirectResponse
    {
        $rule->delete();
        $categorizer->run();
        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Szabály törölve.']);

        return to_route('admin.rules.index');
    }

    /** Saves the whole order sent after a drag and drop, then runs the rules once. A stale list saves nothing. */
    public function reorder(Request $request, Categorizer $categorizer): RedirectResponse
    {
        $ids = $request->input('ids');

        $saved = DB::transaction(function () use ($ids): bool {
            $current = CategorizationRule::query()->orderBy('id')->lockForUpdate()->pluck('id')->all();

            if (! is_array($ids) || ! array_is_list($ids) || count($ids) !== count($current)) {
                return false;
            }

            foreach ($ids as $id) {
                if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
                    return false;
                }
            }

            $ids = array_map(intval(...), $ids);
            $sorted = $ids;
            sort($sorted);

            if ($sorted !== $current) {
                return false;
            }

            foreach ($ids as $position => $id) {
                CategorizationRule::query()->whereKey($id)->update(['sort' => ($position + 1) * SortOrder::STEP]);
            }

            return true;
        });

        if (! $saved) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'A szabályok listája közben megváltozott, frissítettem.']);

            return back();
        }

        $count = $categorizer->run();
        app(ThresholdChecker::class)->run();
        Inertia::flash('toast', ['type' => 'success', 'message' => "Sorrend mentve, {$count} tétel besorolva."]);

        return back();
    }

    private function saved(Categorizer $categorizer, ?string $back = null): RedirectResponse
    {
        $count = $categorizer->run();
        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Szabály mentve, {$count} tétel besorolva."]);

        return $back === null ? to_route('admin.rules.index') : redirect($back);
    }

    /** Only an in-app transactions list URL: no other page, host or protocol-relative address. */
    private static function safeBack(mixed $value): ?string
    {
        if (! is_string($value) || str_contains($value, '\\') || str_starts_with($value, '//')) {
            return null;
        }

        return preg_match('#^/transactions(\?|$)#D', $value) === 1 ? $value : null;
    }

    /**
     * „Mindig így”: the form values taken from the transaction in `from`, or null for an empty form.
     *
     * @return array<string, mixed>|null
     */
    private function prefill(Request $request): ?array
    {
        $from = $request->query('from');

        if (! is_string($from) || ! Str::isUuid($from)) {
            return null;
        }

        /** @var User $admin */
        $admin = $request->user();
        $transaction = Transaction::query()->visibleTo($admin)->where('public_id', $from)
            ->with(['account:id,user_id', 'parts' => fn ($parts) => $parts->orderBy('sort')->orderBy('id'), 'parts.category:id,type'])
            ->first();

        if ($transaction === null) {
            return null;
        }

        $part = $transaction->parts->first();
        $category = $part?->category;
        $pattern = $transaction->counterparty_key ?? TextFold::fold($transaction->counterparty_name);

        $beneficiary = null;
        if ($part !== null && $category?->type === CategoryType::Expense) {
            $beneficiary = match (true) {
                $part->beneficiary_user_id === null => RuleBeneficiary::Shared,
                $part->beneficiary_user_id === $transaction->account->user_id => RuleBeneficiary::Payer,
                default => RuleBeneficiary::User,
            };
        }

        // An item with no partner text at all can only be matched by "empty".
        $noPartnerText = ($transaction->counterparty_key === null || $transaction->counterparty_key === '')
            && TextFold::fold($transaction->counterparty_name) === '';
        $noText = $noPartnerText && TextFold::fold($transaction->description) === '';

        return [
            'field' => $noText ? 'any' : 'counterparty',
            'operator' => $noPartnerText ? 'empty' : 'contains',
            'pattern' => mb_substr($pattern, 0, 100),
            'category_id' => $category?->id,
            'beneficiary' => $beneficiary?->value,
            'beneficiary_user_id' => $beneficiary === RuleBeneficiary::User ? $part->beneficiary_user_id : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        /** @var User $admin */
        $admin = request()->user();

        return [
            'categories' => CategoryTree::options(),
            'accounts' => Account::query()->visibleTo($admin)->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (Account $account) => ['id' => $account->id, 'name' => $account->name])->all(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->all(),
        ];
    }

    /** Minor units as a forint input value with a decimal comma, e.g. `1234,5`. */
    private function forint(?int $minor): string
    {
        if ($minor === null) {
            return '';
        }

        return rtrim(rtrim(number_format($minor / 100, 2, ',', ''), '0'), ',');
    }
}
