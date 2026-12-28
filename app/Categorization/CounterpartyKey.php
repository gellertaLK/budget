<?php

namespace App\Categorization;

/** The normalized partner key of a transaction („LIDL 0123 BUDAPEST” becomes `LIDL`). */
final class CounterpartyKey
{
    public const int MAX_LENGTH = 60;

    public const int MAX_TOKENS = 3;

    /** Folded place names that say nothing about the partner. */
    public const array PLACES = [
        'BUDAPEST', 'BP', 'HU', 'HUN', 'HUNGARY', 'MAGYARORSZAG', 'DEBRECEN', 'SZEGED', 'MISKOLC', 'PECS', 'GYOR',
    ];

    /** Folded legal forms and bank labels. */
    public const array BOILERPLATE = [
        'KFT', 'ZRT', 'NYRT', 'BT', 'KKT', 'EV', 'LTD', 'GMBH', 'INC', 'LLC', 'SRO',
        'VASARLAS', 'KARTYAS', 'KARTYA', 'KARTYAVAL', 'POS', 'ATM', 'ATUTALAS', 'JOVAIRAS', 'TERHELES', 'BESZEDES',
        'DIJ', 'KONYVELES', 'ERTEKNAP', 'KOZLEMENY',
    ];

    /** The first candidate (the name, then each description line) that yields a key wins. */
    public static function from(?string $name, ?string $description): ?string
    {
        $candidates = [$name, ...preg_split('/\R/u', $description ?? '') ?: []];

        foreach ($candidates as $candidate) {
            $key = self::keyOf($candidate);
            if ($key !== '') {
                return $key;
            }
        }

        return null;
    }

    private static function keyOf(?string $text): string
    {
        $folded = TextFold::fold($text);
        // A card-processor prefix: „SUMUP *”, „SQ *”, „ZETTLE_*”, any single word before a star.
        $folded = preg_replace('/^[A-Z0-9_]+\s*\*/', '', $folded) ?? $folded;
        $spaced = preg_replace('/[^A-Z0-9]+/', ' ', $folded) ?? '';

        $tokens = array_filter(
            explode(' ', trim($spaced)),
            static fn (string $token): bool => strlen($token) > 1
                && ! preg_match('/\d/', $token)
                && ! in_array($token, self::PLACES, true)
                && ! in_array($token, self::BOILERPLATE, true),
        );

        return rtrim(substr(implode(' ', array_slice($tokens, 0, self::MAX_TOKENS)), 0, self::MAX_LENGTH));
    }
}
