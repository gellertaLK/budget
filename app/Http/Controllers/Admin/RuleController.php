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
use App\Support\CategoryTree;
use App\Support\SortOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
            'rules' => $rules->map(fn (CategorizationRule $rule) => [
                'id' => $rule->id,
                'field' => $rule->field->value,
                'operator' => $rule->operator->value,
                'pattern' => $rule->pattern,
                'account_name' => $rule->account?->name,
                'direction' => $rule->direction?->value,
                'amount_min_huf_minor' => $rule->amount_min_huf_minor,
                'amount_max_huf_minor' => $rule->amount_max_huf_minor,
                'category_name' => $rule->category->name,
                'beneficiary' => $rule->beneficiary?->value,
                'beneficiary_user_name' => $rule->beneficiaryUser?->name,
                'hides' => $rule->hides,
            ])->all(),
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

    public function edit(CategorizationRule $rule): Response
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
            ...$this->formOptions(),
        ]);
    }

    public function update(RuleRequest $request, CategorizationRule $rule, Categorizer $categorizer): RedirectResponse
    {
        $rule->update($request->ruleAttributes());

        return $this->saved($categorizer);
    }

    public function destroy(CategorizationRule $rule, Categorizer $categorizer): RedirectResponse
    {
        $rule->delete();
        $categorizer->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Szabály törölve.']);

        return to_route('admin.rules.index');
    }

    public function move(Request $request, CategorizationRule $rule, Categorizer $categorizer): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        SortOrder::move(CategorizationRule::query(), $rule, $direction);
        $categorizer->run();

        return back();
    }

    private function saved(Categorizer $categorizer): RedirectResponse
    {
        $count = $categorizer->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Szabály mentve, {$count} tétel besorolva."]);

        return to_route('admin.rules.index');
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
