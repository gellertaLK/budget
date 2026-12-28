<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    /** Only the admin hides, and only items on his own accounts. */
    public function hide(User $user, Transaction $transaction): bool
    {
        return $user->is_admin && $transaction->account->user_id === $user->id;
    }
}
