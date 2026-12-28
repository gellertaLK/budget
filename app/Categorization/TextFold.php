<?php

namespace App\Categorization;

use Illuminate\Support\Str;

/** Accent-, case- and whitespace-insensitive form of a text, for keys and rule matching. */
final class TextFold
{
    public static function fold(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        return trim(preg_replace('/\s+/u', ' ', mb_strtoupper(Str::ascii($text))) ?? '');
    }
}
