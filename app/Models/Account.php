<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id Random uuid used in URLs and props instead of the sequential id
 * @property int $user_id
 * @property int|null $bank_connection_id
 * @property string|null $identification_hash
 * @property string|null $provider_uid
 * @property string|null $iban
 * @property string $name
 * @property string $currency
 * @property bool $is_tracked
 * @property bool $is_hidden
 * @property Carbon|null $last_synced_on
 * @property Carbon|null $history_cutoff_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id', 'bank_connection_id', 'identification_hash', 'provider_uid', 'iban', 'name', 'currency',
    'is_tracked', 'is_hidden', 'last_synced_on', 'history_cutoff_on',
])]
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    use HasPublicId;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<BankConnection, $this> */
    public function bankConnection(): BelongsTo
    {
        return $this->belongsTo(BankConnection::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * An admin sees every account, a member only the ones that are not hidden.
     *
     * @param  Builder<Account>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->is_admin) {
            $query->where($query->qualifyColumn('is_hidden'), false);
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_tracked' => 'boolean',
            'is_hidden' => 'boolean',
            'last_synced_on' => 'date',
            'history_cutoff_on' => 'date',
        ];
    }
}
