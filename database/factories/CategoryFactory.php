<?php

namespace Database\Factories;

use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'parent_id' => null,
            'name' => 'Test category '.fake()->unique()->numerify('###'),
            'type' => CategoryType::Expense,
            'default_beneficiary' => DefaultBeneficiary::Shared,
            'system_key' => null,
            'sort' => 0,
        ];
    }
}
