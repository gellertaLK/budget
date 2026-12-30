<?php

namespace App\Statements\Cib;

/** A parsed CIB monthly statement whose balance chain checks out. */
final readonly class CibStatement
{
    /**
     * @param  string  $iban  Without spaces.
     * @param  list<CibStatementItem>  $items
     */
    public function __construct(
        public string $iban,
        public string $periodFrom,
        public string $periodTo,
        public string $currency,
        public int $openingMinor,
        public int $closingMinor,
        public array $items,
    ) {}
}
