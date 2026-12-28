<?php

namespace Tests\Unit\Categorization;

use App\Categorization\CounterpartyKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CounterpartyKeyTest extends TestCase
{
    /** @return array<string, array{?string, ?string, ?string}> */
    public static function cases(): array
    {
        return [
            'store with number and place' => ['LIDL 0123 BUDAPEST', null, 'LIDL'],
            'case folded' => ['Lidl', null, 'LIDL'],
            'sumup prefix' => ['SUMUP *KAVEZO 12', null, 'KAVEZO'],
            'paypal prefix' => ['PAYPAL *NETFLIX', null, 'NETFLIX'],
            'token with digits' => ['Spotify P1A2B3C4', null, 'SPOTIFY'],
            'punctuation and legal form' => ['TESCO-GLOBAL ÁRUHÁZAK ZRT.', null, 'TESCO GLOBAL ARUHAZAK'],
            'person name' => ['Kovács Anna', null, 'KOVACS ANNA'],
            'description line after boilerplate' => [null, "Kártyás vásárlás\nLIDL 0123 BUDAPEST", 'LIDL'],
            'only boilerplate and date' => [null, 'VÁSÁRLÁS 2026.07.01 POS', null],
            'blank' => ['', '   ', null],
            'only digits' => ['12345678', null, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_key(?string $name, ?string $description, ?string $expected): void
    {
        $this->assertSame($expected, CounterpartyKey::from($name, $description));
    }

    public function test_key_is_at_most_60_characters(): void
    {
        $key = CounterpartyKey::from(str_repeat('A', 30).' '.str_repeat('B', 30).' '.str_repeat('C', 30), null);

        $this->assertNotNull($key);
        $this->assertLessThanOrEqual(60, strlen($key));
    }
}
