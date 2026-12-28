<?php

namespace App\Models;

use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property CategoryType $type
 * @property DefaultBeneficiary|null $default_beneficiary
 * @property string|null $system_key
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['parent_id', 'name', 'type', 'default_beneficiary', 'system_key', 'sort'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * Look up a built-in category (`income`, `transfer`); fails when the seeder has not run.
     */
    public static function system(string $key): self
    {
        return static::query()->where('system_key', $key)->firstOrFail();
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<TransactionPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(TransactionPart::class);
    }

    /** @return HasMany<CategorizationRule, $this> */
    public function rules(): HasMany
    {
        return $this->hasMany(CategorizationRule::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => CategoryType::class,
            'default_beneficiary' => DefaultBeneficiary::class,
        ];
    }
}
