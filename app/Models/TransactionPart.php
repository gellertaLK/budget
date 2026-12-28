<?php

namespace App\Models;

use App\Enums\CategorizedBy;
use Database\Factories\TransactionPartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $transaction_id
 * @property int $amount_huf_minor
 * @property int|null $category_id
 * @property int|null $beneficiary_user_id Null means shared (közös)
 * @property CategorizedBy|null $categorized_by
 * @property bool $is_hidden
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['transaction_id', 'amount_huf_minor', 'category_id', 'beneficiary_user_id', 'categorized_by', 'is_hidden', 'sort'])]
class TransactionPart extends Model
{
    /** @use HasFactory<TransactionPartFactory> */
    use HasFactory;

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_user_id');
    }

    /**
     * An admin sees every part. A member sees the parts that are not hidden, of a transaction they can see.
     *
     * @param  Builder<TransactionPart>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->is_admin) {
            return;
        }

        $query
            ->where($query->qualifyColumn('is_hidden'), false)
            ->whereHas('transaction', fn (Builder $transaction) => $transaction->visibleTo($user));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_huf_minor' => 'integer',
            'categorized_by' => CategorizedBy::class,
            'is_hidden' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
