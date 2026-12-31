<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string $password
 * @property bool $is_admin
 * @property bool $is_active
 * @property bool $notify_new_transactions
 * @property int|null $threshold_warning_percent
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'username', 'password', 'is_admin', 'is_active', 'notify_new_transactions', 'threshold_warning_percent'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    /** @var array<string, mixed> mirrors the column default, so a freshly created model reads it too */
    protected $attributes = ['notify_new_transactions' => true, 'threshold_warning_percent' => 80];

    /** @return HasMany<SpendingThreshold, $this> */
    public function thresholds(): HasMany
    {
        return $this->hasMany(SpendingThreshold::class);
    }

    /**
     * Usernames are always stored trimmed and lowercase.
     *
     * @return Attribute<string, string>
     */
    protected function username(): Attribute
    {
        return Attribute::set(fn (string $value) => mb_strtolower(trim($value)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'notify_new_transactions' => 'boolean',
            'threshold_warning_percent' => 'integer',
        ];
    }
}
