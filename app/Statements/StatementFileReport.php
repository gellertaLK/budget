<?php

namespace App\Statements;

/**
 * What the import would do with one uploaded statement file: counts only, never statement text.
 * `items` = `toImport` + `fromBank` + `alreadyLoaded`; `compared` ≥ `matched` ≥ `sameKey`, `sameText`.
 */
final readonly class StatementFileReport
{
    /**
     * @param  int  $index  The file's position in the upload, from 0.
     * @param  ?string  $error  Hungarian, user-facing; when set, every count is 0 and the period is null.
     * @param  int  $fromBank  Items on or after the cutoff, or just before it with a bank pair.
     * @param  int  $compared  Items on or after the cutoff.
     * @param  int  $matched  Compared items with a bank item of the same day and amount.
     * @param  int  $sameKey  Matched items whose partner key equals the bank item's.
     * @param  int  $sameText  Matched items whose folded partner name and description equal the bank item's.
     */
    public function __construct(
        public int $index,
        public ?string $error,
        public ?string $periodFrom,
        public ?string $periodTo,
        public int $items,
        public int $toImport,
        public int $fromBank,
        public int $alreadyLoaded,
        public int $compared,
        public int $matched,
        public int $sameKey,
        public int $sameText,
    ) {}

    public static function failed(int $index, string $error): self
    {
        return new self($index, $error, null, null, 0, 0, 0, 0, 0, 0, 0, 0);
    }

    /** @return array{index: int, error: ?string, period_from: ?string, period_to: ?string, items: int, to_import: int, from_bank: int, already_loaded: int, compared: int, matched: int, same_key: int, same_text: int} */
    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'error' => $this->error,
            'period_from' => $this->periodFrom,
            'period_to' => $this->periodTo,
            'items' => $this->items,
            'to_import' => $this->toImport,
            'from_bank' => $this->fromBank,
            'already_loaded' => $this->alreadyLoaded,
            'compared' => $this->compared,
            'matched' => $this->matched,
            'same_key' => $this->sameKey,
            'same_text' => $this->sameText,
        ];
    }
}
