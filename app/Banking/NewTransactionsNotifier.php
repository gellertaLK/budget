<?php

namespace App\Banking;

use App\Enums\TransactionSource;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\NewTransactionsSynced;
use Illuminate\Support\Facades\Log;
use Throwable;

/** After a sync, tells each opted-in user how many new items they can see. */
class NewTransactionsNotifier
{
    /**
     * @param  int  $afterId  the highest transaction id before the sync; later ids are the new ones
     * @return int the number of users notified
     */
    public function notify(int $afterId): int
    {
        $notified = 0;

        $users = User::query()
            ->where('is_active', true)
            ->where('notify_new_transactions', true)
            ->orderBy('id')
            ->get();

        foreach ($users as $user) {
            $count = Transaction::query()->visibleTo($user)->where('transactions.id', '>', $afterId)
                ->where('transactions.source', TransactionSource::Bank->value)
                ->count();

            if ($count < 1) {
                continue;
            }

            try {
                $user->notify(new NewTransactionsSynced($count));
                $notified++;
            } catch (Throwable $e) {
                Log::warning('New transactions notification failed.', [
                    'user_id' => $user->id,
                    'error' => class_basename($e),
                ]);
            }
        }

        return $notified;
    }
}
