<?php

namespace App\Models;

use App\Enums\ConnectionStatus;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Database\Factories\BankConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $public_id Random uuid used in URLs and props instead of the sequential id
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

    use HasPublicId;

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

    /**
     * Admins see every connection, members only their own.
     *
     * @param  Builder<BankConnection>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->is_admin) {
            $query->where($query->qualifyColumn('user_id'), $user->id);
        }
    }

    /**
     * The owner, plus the admin(s) when the owner is not one. A member never gets an admin's connection problems.
     *
     * @return Collection<int, User>
     */
    public function alertRecipients(): Collection
    {
        $owner = $this->user;

        if ($owner->is_admin) {
            return collect([$owner]);
        }

        return User::where('is_admin', true)->get()->push($owner)->unique('id')->values();
    }

    /** Calendar days from today to the consent's last day, both in Budapest time; null without a validity date. */
    public function daysLeft(CarbonImmutable $now): ?int
    {
        if ($this->valid_until === null) {
            return null;
        }

        $today = $now->setTimezone('Europe/Budapest')->startOfDay();
        $until = CarbonImmutable::instance($this->valid_until)->setTimezone('Europe/Budapest')->startOfDay();

        return (int) $today->diffInDays($until, false);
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
