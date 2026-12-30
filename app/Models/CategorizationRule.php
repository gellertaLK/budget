<?php

namespace App\Models;

use App\Categorization\TextFold;
use App\Enums\Direction;
use App\Enums\RuleBeneficiary;
use App\Enums\RuleField;
use App\Enums\RuleOperator;
use Database\Factories\CategorizationRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An admin's categorization rule. The rules are tried by `sort` and the first match wins (see Categorizer).
 *
 * @property int $id
 * @property int $sort
 * @property RuleField $field
 * @property RuleOperator $operator
 * @property string $pattern
 * @property int|null $account_id
 * @property Direction|null $direction
 * @property int|null $amount_min_huf_minor Absolute forint amount, inclusive
 * @property int|null $amount_max_huf_minor Absolute forint amount, inclusive
 * @property int $category_id
 * @property RuleBeneficiary|null $beneficiary Null means the category's default
 * @property int|null $beneficiary_user_id Set only for RuleBeneficiary::User
 * @property bool $hides Hides the matched items; acts only on an admin's accounts
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sort', 'field', 'operator', 'pattern', 'account_id', 'direction', 'amount_min_huf_minor', 'amount_max_huf_minor',
    'category_id', 'beneficiary', 'beneficiary_user_id', 'hides',
])]
class CategorizationRule extends Model
{
    /** @use HasFactory<CategorizationRuleFactory> */
    use HasFactory;

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function beneficiaryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_user_id');
    }

    /**
     * Whether the transaction meets every condition of the rule. It does not look at `hides`; the Categorizer does.
     * An `Empty` rule ignores the pattern and needs the chosen text to be missing; the other operators never match
     * an empty pattern.
     */
    public function matches(Transaction $transaction): bool
    {
        $amount = abs($transaction->amount_huf_minor);
        $direction = $transaction->amount_minor < 0 ? Direction::Debit : Direction::Credit;

        if (($this->account_id !== null && $this->account_id !== $transaction->account_id)
            || ($this->direction !== null && $this->direction !== $direction)
            || ($this->amount_min_huf_minor !== null && $amount < $this->amount_min_huf_minor)
            || ($this->amount_max_huf_minor !== null && $amount > $this->amount_max_huf_minor)) {
            return false;
        }

        if ($this->operator === RuleOperator::Empty) {
            return match ($this->field) {
                RuleField::Counterparty => $this->counterparties($transaction) === [],
                RuleField::Description => TextFold::fold($transaction->description) === '',
                RuleField::Any => $this->counterparties($transaction) === [] && TextFold::fold($transaction->description) === '',
            };
        }

        $pattern = TextFold::fold($this->pattern);

        if ($pattern === '') {
            return false;
        }

        $subjects = match ($this->field) {
            RuleField::Counterparty => $this->counterparties($transaction),
            RuleField::Description => [TextFold::fold($transaction->description)],
            RuleField::Any => [...$this->counterparties($transaction), TextFold::fold($transaction->description)],
        };

        foreach ($subjects as $subject) {
            if ($this->operator === RuleOperator::Equals ? $subject === $pattern : str_contains($subject, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The folded partner name and the partner key: a rule made from the key (the prefill) must match its own item.
     *
     * @return list<string>
     */
    private function counterparties(Transaction $transaction): array
    {
        $subjects = [TextFold::fold($transaction->counterparty_name)];

        if ($transaction->counterparty_key !== null) {
            $subjects[] = TextFold::fold($transaction->counterparty_key);
        }

        return array_values(array_filter($subjects, fn (string $subject): bool => $subject !== ''));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'field' => RuleField::class,
            'operator' => RuleOperator::class,
            'direction' => Direction::class,
            'amount_min_huf_minor' => 'integer',
            'amount_max_huf_minor' => 'integer',
            'beneficiary' => RuleBeneficiary::class,
            'hides' => 'boolean',
        ];
    }
}
