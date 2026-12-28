<?php

namespace App\Banking;

final readonly class BankTransactionData
{
    /** @param string $amount Decimal string such as "12.34", always positive; the sign is in $isDebit. */
    public function __construct(
        public ?string $entryReference,
        public string $amount,
        public string $currency,
        public bool $isDebit,
        public ?string $bookingDate,
        public ?string $valueDate,
        public ?string $transactionDate,
        public ?string $counterpartyName,
        public ?string $counterpartyIban,
        public string $description,
        public ?string $merchantCategoryCode,
    ) {}
}
