<?php

namespace App\Support;

class Money
{
    /**
     * Rounds a decimal string to an integer string, halves away from zero.
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    public static function roundHalfAwayFromZero(string $value): string
    {
        $rounded = str_starts_with($value, '-')
            ? bcsub($value, '0.5', 6)
            : bcadd($value, '0.5', 6);

        $integer = bcadd($rounded, '0', 0);

        return $integer === '-0' ? '0' : $integer;
    }
}
