<?php

namespace Database\Factories;

use App\Models\ExchangeRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExchangeRate>
 */
class ExchangeRateFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'rate_on' => fake()->unique()->date(),
            'currency' => 'EUR',
            'huf_per_unit' => '400.000000',
        ];
    }
}
