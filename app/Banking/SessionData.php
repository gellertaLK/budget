<?php

namespace App\Banking;

use Carbon\CarbonImmutable;

final readonly class SessionData
{
    /** @param list<BankAccountData> $accounts */
    public function __construct(
        public string $sessionId,
        public CarbonImmutable $validUntil,
        public array $accounts,
    ) {}
}
