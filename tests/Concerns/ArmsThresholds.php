<?php

namespace Tests\Concerns;

use App\Enums\CategoryType;
use App\Enums\ThresholdScope;
use App\Models\Account;
use App\Models\Category;
use App\Models\SpendingThreshold;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Notifications\ThresholdReached;
use Illuminate\Support\Facades\Notification;

/** A user whose household threshold is already crossed this month, so any check that runs produces one push. */
trait ArmsThresholds
{
    protected function armCrossedThreshold(User $user): void
    {
        Notification::fake();

        $category = Category::factory()->create(['name' => 'Küszöbös', 'type' => CategoryType::Expense]);
        $account = Account::factory()->for($user)->create();
        $tx = Transaction::factory()->forAccount($account)->create([
            'booked_on' => now('Europe/Budapest')->toDateString(),
            'amount_minor' => -150000,
            'amount_huf_minor' => -150000,
            'visible_to_member_at' => now()->subDay(),
        ]);
        TransactionPart::factory()->for($tx)->create(['amount_huf_minor' => -150000, 'category_id' => $category->id]);
        SpendingThreshold::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'scope' => ThresholdScope::Household,
            'amount_huf_minor' => 100000,
        ]);
    }

    protected function assertThresholdPushed(User $user): void
    {
        Notification::assertSentToTimes($user, ThresholdReached::class, 1);
    }
}
