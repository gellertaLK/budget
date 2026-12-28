<?php

namespace App\Banking;

final readonly class BankAccountData
{
    public function __construct(
        public string $uid,
        public string $identificationHash,
        public ?string $iban,
        public ?string $name,
        public string $currency,
    ) {}
}
