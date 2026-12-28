<?php

namespace App\Models;

use App\Enums\TransactionSource;
use Carbon\CarbonImmutable;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $public_id Random uuid used in URLs and props instead of the sequential id
 * @property int $account_id
 * @property int|null $transfer_peer_id The other leg of an own-account transfer
 * @property Carbon $booked_on
 * @property int $amount_minor
 * @property string $currency
 * @property int $amount_huf_minor
 * @property string|null $counterparty_name
 * @property string|null $counterparty_key Normalized partner key, see CounterpartyKey
 * @property string|null $counterparty_iban
 * @property string|null $description
 * @property string|null $merchant_category_code
 * @property string|null $entry_reference
 * @property string $dedup_key
 * @property TransactionSource $source
 * @property Carbon $imported_at
 * @property Carbon $visible_to_member_at
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|string|null $visible_amount_huf_minor Set by withVisibleAmount()
 * @property int|string|null $parts_total_huf_minor Set by withSum('parts', 'amount_huf_minor')
 */
#[Fillable([
    'account_id', 'booked_on', 'amount_minor', 'currency', 'amount_huf_minor', 'counterparty_name',
    'counterparty_key', 'counterparty_iban', 'description', 'merchant_category_code', 'entry_reference', 'dedup_key', 'source',
    'imported_at', 'visible_to_member_at', 'note', 'transfer_peer_id',
])]
class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    /** How long an admin's new item stays hidden from the member, so the admin can hide it first. */
    public const int MEMBER_DELAY_HOURS = 24;

    /**
     * When a freshly imported item becomes visible to the member: delayed for an admin's account, at once otherwise.
     */
    public static function memberVisibleAt(Account $account, CarbonImmutable $importedAt): CarbonImmutable
    {
        return $account->user->is_admin ? $importedAt->addHours(self::MEMBER_DELAY_HOURS) : $importedAt;
    }

    protected static function booted(): void
    {
        // The database default covers raw inserts; this one gives a model made through Eloquent its id in memory.
        static::creating(function (self $transaction): void {
            if (empty($transaction->public_id)) {
                $transaction->public_id = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transferPeer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transfer_peer_id');
    }

    /** @return HasMany<TransactionPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(TransactionPart::class);
    }

    /**
     * An admin sees everything. A member sees a transaction once its delay is over, when its account
     * is not hidden and at least one of its parts is not hidden.
     *
     * @param  Builder<Transaction>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->is_admin) {
            return;
        }

        $query
            ->where($query->qualifyColumn('visible_to_member_at'), '<=', now())
            ->whereHas('account', fn (Builder $account) => $account->visibleTo($user))
            ->whereHas('parts', fn (Builder $part) => $part->where('is_hidden', false));
    }

    /**
     * Adds `visible_amount_huf_minor` (int): the sum of the parts the user may see through the TransactionPart scope,
     * so 0 for a transaction the user cannot see; all parts for an admin.
     *
     * @param  Builder<Transaction>  $query
     */
    public function scopeWithVisibleAmount(Builder $query, User $user): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }

        $sum = TransactionPart::query()
            ->visibleTo($user)
            ->selectRaw('coalesce(sum(transaction_parts.amount_huf_minor), 0)::bigint')
            ->whereColumn('transaction_parts.transaction_id', $query->qualifyColumn('id'));

        $query->addSelect(['visible_amount_huf_minor' => $sum]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'booked_on' => 'date',
            'amount_minor' => 'integer',
            'amount_huf_minor' => 'integer',
            'visible_amount_huf_minor' => 'integer',
            'source' => TransactionSource::class,
            'imported_at' => 'datetime',
            'visible_to_member_at' => 'datetime',
        ];
    }
}
