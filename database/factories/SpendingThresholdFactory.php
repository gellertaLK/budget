<?php

namespace Database\Factories;

use App\Enums\ThresholdScope;
use App\Models\Category;
use App\Models\SpendingThreshold;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpendingThreshold>
 */
class SpendingThresholdFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => Category::factory(),
            'scope' => ThresholdScope::Household,
            'amount_huf_minor' => 20000000,
        ];
    }
}
