<?php

namespace App\Http\Requests\Admin;

use App\Enums\Direction;
use App\Enums\RuleBeneficiary;
use App\Enums\RuleField;
use App\Enums\RuleOperator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RuleRequest extends FormRequest
{
    private const string AMOUNT_FORMAT = '/^\d{1,9}(\.\d{1,2})?$/';

    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'pattern' => is_string($this->input('pattern')) ? trim($this->input('pattern')) : null,
            'amount_min' => $this->normalizedAmount('amount_min'),
            'amount_max' => $this->normalizedAmount('amount_max'),
        ], fn (mixed $value) => $value !== null));
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'field' => ['required', Rule::enum(RuleField::class)],
            'operator' => ['required', Rule::enum(RuleOperator::class)],
            'pattern' => [
                Rule::requiredIf(fn () => $this->input('operator') !== RuleOperator::Empty->value),
                'nullable', 'string', 'max:100',
            ],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'direction' => ['nullable', Rule::enum(Direction::class)],
            'amount_min' => ['nullable', 'string', 'regex:'.self::AMOUNT_FORMAT],
            'amount_max' => ['nullable', 'string', 'regex:'.self::AMOUNT_FORMAT],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'beneficiary' => ['nullable', Rule::enum(RuleBeneficiary::class)],
            'beneficiary_user_id' => [
                Rule::requiredIf(fn () => $this->input('beneficiary') === RuleBeneficiary::User->value),
                'nullable', 'integer', Rule::exists('users', 'id'),
            ],
            'hides' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount_min.regex' => 'Forintösszeget adj meg, például 1 234,5.',
            'amount_max.regex' => 'Forintösszeget adj meg, például 1 234,5.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $min = $this->minor('amount_min');
            $max = $this->minor('amount_max');

            if ($min !== null && $max !== null && $min > $max) {
                $validator->errors()->add('amount_min', 'A legkisebb összeg nem lehet nagyobb a legnagyobbnál.');
            }
        }];
    }

    /**
     * The columns to store; the amounts are absolute minor units, and a user id is kept only for a named user.
     *
     * @return array<string, mixed>
     */
    public function ruleAttributes(): array
    {
        $beneficiary = RuleBeneficiary::tryFrom($this->string('beneficiary')->toString());
        $operator = RuleOperator::from($this->string('operator')->toString());

        return [
            'field' => RuleField::from($this->string('field')->toString()),
            'operator' => $operator,
            'pattern' => $operator === RuleOperator::Empty ? '' : $this->string('pattern')->toString(),
            'account_id' => $this->filled('account_id') ? $this->integer('account_id') : null,
            'direction' => Direction::tryFrom($this->string('direction')->toString()),
            'amount_min_huf_minor' => $this->minor('amount_min'),
            'amount_max_huf_minor' => $this->minor('amount_max'),
            'category_id' => $this->integer('category_id'),
            'beneficiary' => $beneficiary,
            'beneficiary_user_id' => $beneficiary === RuleBeneficiary::User ? $this->integer('beneficiary_user_id') : null,
            'hides' => $this->boolean('hides'),
        ];
    }

    /** Drops spaces and turns the decimal comma into a point; null leaves the input alone. */
    private function normalizedAmount(string $key): ?string
    {
        $value = $this->input($key);

        if (! is_string($value)) {
            return null;
        }

        return str_replace(',', '.', preg_replace('/[\s\x{00A0}]+/u', '', $value) ?? $value);
    }

    private function minor(string $key): ?int
    {
        $value = $this->input($key);

        if (! is_string($value) || $value === '') {
            return null;
        }

        /** @var numeric-string $value validated against AMOUNT_FORMAT */
        return (int) bcmul($value, '100', 0);
    }
}
