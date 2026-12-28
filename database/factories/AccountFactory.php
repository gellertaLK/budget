<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'bank_connection_id' => null,
            'identification_hash' => fake()->unique()->sha256(),
            'iban' => 'HU00'.fake()->unique()->numerify('####################'),
            'name' => 'Test account '.fake()->unique()->numerify('###'),
            'currency' => 'HUF',
            'is_tracked' => true,
            'is_hidden' => false,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_hidden' => true]);
    }
}
