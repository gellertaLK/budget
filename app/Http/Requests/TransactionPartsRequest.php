<?php

namespace App\Http\Requests;

use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The transaction is already resolved through the visibility scope, so whoever gets here may see it.
 * Messages only ever mention the amount this user may see.
 */
class TransactionPartsRequest extends FormRequest
{
    private const int MAX_PARTS = 10;

    private const int MAX_NOTE = 500;

    private const int MAX_AMOUNT = 999_999_999_999;

    public function authorize(): bool
    {
        return $this->route('transaction') instanceof Transaction;
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        $rules = [
            'parts' => ['required', 'array', 'min:1', 'max:'.self::MAX_PARTS],
            'parts.*.amount_huf_minor' => ['required', 'integer', 'between:-'.self::MAX_AMOUNT.','.self::MAX_AMOUNT],
            'parts.*.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'parts.*.beneficiary_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
        ];

        // Only the admin hides; for the member the input is ignored, so it is not even validated.
        if ($this->actor()->is_admin) {
            $rules['parts.*.is_hidden'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'parts' => 'részek',
            'parts.*.amount_huf_minor' => 'összeg',
            'parts.*.category_id' => 'kategória',
            'parts.*.beneficiary_user_id' => 'kire ment',
            'parts.*.is_hidden' => 'elrejtés',
            'note' => 'megjegyzés',
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateHiding($validator);
            $this->validateAmounts($validator);
        }];
    }

    /** The sum the new parts must reach: everything for the admin, the visible parts for the member. */
    public function expectedTotal(): int
    {
        $transaction = $this->transaction();

        if ($this->actor()->is_admin) {
            return $transaction->amount_huf_minor;
        }

        return (int) TransactionPart::query()
            ->visibleTo($this->actor())
            ->where('transaction_id', $transaction->id)
            ->sum('amount_huf_minor');
    }

    private function validateHiding(Validator $validator): void
    {
        if (! $this->actor()->is_admin) {
            return;
        }

        $ownAccount = $this->transaction()->account->user_id === $this->actor()->id;

        foreach ((array) $this->input('parts') as $index => $part) {
            if (! $ownAccount && ! empty($part['is_hidden'])) {
                $validator->errors()->add("parts.$index.is_hidden", 'Csak a saját számládon lévő tételt rejtheted el.');
            }
        }
    }

    private function validateAmounts(Validator $validator): void
    {
        $expected = $this->expectedTotal();
        $amounts = array_map(fn (array $part): int => (int) $part['amount_huf_minor'], array_values((array) $this->input('parts')));

        if ($expected === 0) {
            if ($amounts !== [0]) {
                $validator->errors()->add('parts', 'Nulla összegű tétel csak egy részből állhat, nulla összeggel.');
            }

            return;
        }

        foreach ($amounts as $amount) {
            if ($amount === 0 || ($amount > 0) !== ($expected > 0)) {
                $validator->errors()->add('parts', 'A rész nem lehet nulla, és az előjele egyezzen a tételével.');

                return;
            }
        }

        if (array_sum($amounts) !== $expected) {
            $validator->errors()->add('parts', 'A részek összege '.self::forint($expected).' kell legyen.');
        }
    }

    /** Whole forints, a plain space between thousands and the sign kept: -700000 becomes "-7 000 Ft". */
    private static function forint(int $minor): string
    {
        return number_format(intdiv($minor, 100), 0, ',', ' ').' Ft';
    }

    private function transaction(): Transaction
    {
        /** @var Transaction $transaction */
        $transaction = $this->route('transaction');

        return $transaction;
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
