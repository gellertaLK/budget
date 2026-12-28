<?php

namespace Database\Factories;

use App\Enums\TransactionSource;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $amount = -fake()->numberBetween(1000, 5000000);

        return [
            'account_id' => Account::factory(),
            'booked_on' => fake()->date(),
            'amount_minor' => $amount,
            'currency' => 'HUF',
            'amount_huf_minor' => $amount,
            'counterparty_name' => 'Test Shop '.fake()->numerify('##'),
            'counterparty_iban' => null,
            'description' => 'Test purchase',
            'dedup_key' => fake()->unique()->sha1(),
            'source' => TransactionSource::Bank,
            'imported_at' => now(),
            'visible_to_member_at' => now(),
        ];
    }

    /**
     * Put the transaction on the given account, in the account's currency.
     */
    public function forAccount(Account $account): static
    {
        return $this->state(['account_id' => $account->id, 'currency' => $account->currency]);
    }
}
