<?php

namespace App\Rates;

use Carbon\CarbonImmutable;

interface ExchangeRates
{
    /**
     * HUF value of one unit of the currency on the given date, as a decimal string.
     */
    public function hufPerUnit(string $currency, CarbonImmutable $date): string;
}
