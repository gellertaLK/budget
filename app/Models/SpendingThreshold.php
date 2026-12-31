<?php

namespace App\Models;

use App\Enums\ThresholdScope;
use Database\Factories\SpendingThresholdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $category_id
 * @property ThresholdScope $scope
 * @property int $amount_huf_minor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'category_id', 'scope', 'amount_huf_minor'])]
class SpendingThreshold extends Model
{
    /** @use HasFactory<SpendingThresholdFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ThresholdNotification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(ThresholdNotification::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scope' => ThresholdScope::class,
            'amount_huf_minor' => 'integer',
        ];
    }
}
