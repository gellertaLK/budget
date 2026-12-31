<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A marker that a threshold's warning or exceeded push went out for a month.
 *
 * @property int $id
 * @property int $spending_threshold_id
 * @property string $month Y-m
 * @property string $kind warning|exceeded
 * @property Carbon|null $created_at
 */
#[Fillable(['spending_threshold_id', 'month', 'kind'])]
class ThresholdNotification extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<SpendingThreshold, $this> */
    public function threshold(): BelongsTo
    {
        return $this->belongsTo(SpendingThreshold::class, 'spending_threshold_id');
    }
}
