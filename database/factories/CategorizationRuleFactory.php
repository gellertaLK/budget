<?php

namespace Database\Factories;

use App\Enums\RuleField;
use App\Enums\RuleOperator;
use App\Models\CategorizationRule;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CategorizationRule>
 */
class CategorizationRuleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sort' => 10,
            'field' => RuleField::Counterparty,
            'operator' => RuleOperator::Contains,
            'pattern' => 'Test partner '.fake()->unique()->numerify('###'),
            'account_id' => null,
            'direction' => null,
            'amount_min_huf_minor' => null,
            'amount_max_huf_minor' => null,
            'category_id' => Category::factory(),
            'beneficiary' => null,
            'beneficiary_user_id' => null,
            'hides' => false,
        ];
    }
}
