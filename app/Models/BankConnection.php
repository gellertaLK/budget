<?php

namespace App\Models;

use App\Enums\ConnectionStatus;
use Database\Factories\BankConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $aspsp_name
 * @property string $aspsp_country
 * @property string|null $session_id
 * @property Carbon|null $valid_until
 * @property ConnectionStatus $status
 * @property int $consecutive_failures
 * @property string|null $last_error
 * @property Carbon|null $last_synced_at
 * @property Carbon|null $reminded_10_at
 * @property Carbon|null $reminded_3_at
 * @property Carbon|null $expired_notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id', 'aspsp_name', 'aspsp_country', 'session_id', 'valid_until', 'status',
    'consecutive_failures', 'last_error', 'last_synced_at', 'reminded_10_at', 'reminded_3_at', 'expired_notified_at',
])]
class BankConnection extends Model
{
    /** @use HasFactory<BankConnectionFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Account, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ConnectionStatus::class,
            'valid_until' => 'datetime',
            'last_synced_at' => 'datetime',
            'reminded_10_at' => 'datetime',
            'reminded_3_at' => 'datetime',
            'expired_notified_at' => 'datetime',
        ];
    }
}
