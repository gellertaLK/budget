<?php

namespace App\Statements\Cib;

/** One item of a CIB monthly statement, as printed (dates Y-m-d, amounts in minor units). */
final readonly class CibStatementItem
{
    /**
     * @param  int  $position  From 1, in statement order.
     * @param  string  $type  Text of the item's first line before the first `;`.
     * @param  string  $reference  Text of the item's first line after the first `;` ('' if none).
     * @param  ?int  $balanceMinor  The printed balance after the item, null when not printed.
     * @param  list<string>  $lines  The description lines from the second line on, without the value date.
     */
    public function __construct(
        public int $position,
        public string $bookedOn,
        public string $valueDate,
        public string $type,
        public string $reference,
        public int $amountMinor,
        public ?int $balanceMinor,
        public array $lines,
    ) {}
}
