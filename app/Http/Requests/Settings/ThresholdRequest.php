<?php

namespace App\Http\Requests\Settings;

use App\Enums\CategoryType;
use App\Enums\ThresholdScope;
use App\Models\SpendingThreshold;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ThresholdRequest extends FormRequest
{
    public function authorize(): bool
    {
        $threshold = $this->route('threshold');

        // Another user's threshold does not exist as far as this user can tell.
        abort_if($threshold instanceof SpendingThreshold && $threshold->user_id !== $this->user()?->id, 404);

        return true;
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')
                ->where('type', CategoryType::Expense->value)->whereNull('parent_id')],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'scope' => ['required', Rule::enum(ThresholdScope::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['category_id.exists' => 'Válassz kiadási főkategóriát.'];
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

            $current = $this->route('threshold');
            $currentId = $current instanceof SpendingThreshold ? $current->id : null;

            $taken = SpendingThreshold::query()
                ->where('user_id', $this->user()?->id)
                ->where('category_id', $this->integer('category_id'))
                ->where('scope', $this->string('scope')->toString())
                ->when($currentId !== null, fn ($query) => $query->whereKeyNot($currentId))
                ->exists();

            if ($taken) {
                $validator->errors()->add('category_id', 'Erre a kategóriára ezzel a hatókörrel már van küszöböd.');
            }
        }];
    }

    /**
     * @return array{category_id: int, amount_huf_minor: int, scope: ThresholdScope}
     */
    public function thresholdAttributes(): array
    {
        return [
            'category_id' => $this->integer('category_id'),
            'amount_huf_minor' => $this->integer('amount') * 100,
            'scope' => ThresholdScope::from($this->string('scope')->toString()),
        ];
    }
}
