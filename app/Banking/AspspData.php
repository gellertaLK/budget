<?php

namespace App\Banking;

final readonly class AspspData
{
    public function __construct(
        public string $name,
        public string $country,
        public int $maximumConsentValiditySeconds,
        public bool $beta,
    ) {}
}
