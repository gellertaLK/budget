<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Reports\PartKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The transactions list filters read from the query string. A value that does not parse means "no filter".
 * Category, beneficiary and type are part-level: they match the parts a user can see, the caller scopes the visibility.
 */
final readonly class TransactionFilters
{
    public const string NONE = 'none';

    public const string SHARED = 'shared';

    /**
     * @param  int|'none'|null  $category  a category id (its children match too) or `none` for uncategorized
     * @param  int|'shared'|null  $beneficiary  a user id, or `shared` for no beneficiary
     */
    public function __construct(
        public int|string|null $category,
        public int|string|null $beneficiary,
        public bool $hidden,
        public ?PartKind $type = null,
    ) {}

    public static function fromRequest(Request $request, User $user): self
    {
        $category = $request->query('category');
        $beneficiary = $request->query('beneficiary');

        return new self(
            category: $category === self::NONE ? self::NONE : self::id($category),
            beneficiary: $beneficiary === self::SHARED ? self::SHARED : self::id($beneficiary),
            // Only the admin may ask for hidden items; for the member the parameter does not exist.
            hidden: $user->is_admin && $request->query('hidden') === '1',
            type: PartKind::tryFromQuery($request->query('type')),
        );
    }

    public function hasPartFilter(): bool
    {
        return $this->category !== null || $this->beneficiary !== null || $this->type !== null;
    }

    /**
     * Narrows a TransactionPart query to the parts matching the category, beneficiary and type filters.
     *
     * @param  Builder<TransactionPart>  $parts
     */
    public function applyToParts(Builder $parts): void
    {
        if ($this->category === self::NONE) {
            $parts->whereNull('category_id');
        } elseif (is_int($this->category)) {
            $parts->whereIn('category_id', Category::query()
                ->select('id')
                ->where('id', $this->category)
                ->orWhere('parent_id', $this->category));
        }

        if ($this->beneficiary === self::SHARED) {
            $parts->whereNull('beneficiary_user_id');
        } elseif (is_int($this->beneficiary)) {
            $parts->where('beneficiary_user_id', $this->beneficiary);
        }

        $this->type?->apply($parts);
    }

    /**
     * Narrows a Transaction query to items with a hidden part or on a hidden account.
     *
     * @param  Builder<Transaction>  $transactions
     */
    public function applyHidden(Builder $transactions): void
    {
        $transactions->where(fn (Builder $q) => $q
            ->whereHas('parts', fn (Builder $p) => $p->where('is_hidden', true))
            ->orWhereHas('account', fn (Builder $a) => $a->where('is_hidden', true)));
    }

    private static function id(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) && strlen($value) <= 18 ? (int) $value : null;
    }
}
