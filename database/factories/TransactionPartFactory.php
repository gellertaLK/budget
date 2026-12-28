<?php

namespace Database\Factories;

use App\Models\Transaction;
use App\Models\TransactionPart;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransactionPart>
 */
class TransactionPartFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'transaction_id' => Transaction::factory(),
            'amount_huf_minor' => -fake()->numberBetween(1000, 5000000),
            'category_id' => null,
            'beneficiary_user_id' => null,
            'categorized_by' => null,
            'is_hidden' => false,
            'sort' => 0,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_hidden' => true]);
    }
}
