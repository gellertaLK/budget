<?php

namespace Database\Factories;

use App\Enums\ConnectionStatus;
use App\Models\BankConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankConnection>
 */
class BankConnectionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'aspsp_name' => 'Test Bank '.fake()->unique()->numerify('###'),
            'aspsp_country' => 'HU',
            'session_id' => fake()->uuid(),
            'valid_until' => now()->addDays(90),
            'status' => ConnectionStatus::Active,
        ];
    }
}
