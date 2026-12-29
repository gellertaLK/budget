<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A random uuid for URLs and props instead of the sequential id, so a gap in the ids cannot reveal hidden rows.
 * The database default covers raw inserts; the hook gives a model made through Eloquent its id in memory.
 *
 * @property string $public_id
 *
 * @mixin Model
 */
trait HasPublicId
{
    protected static function bootHasPublicId(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->public_id)) {
                $model->public_id = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
