<?php

namespace Tests\Unit\Rates;

use App\Models\ExchangeRate;
use App\Rates\ExchangeRates;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class MnbExchangeRatesTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://www.mnb.hu/arfolyamok.asmx';

    /** @param  list<string>  $days  inner Day elements */
    private function fakeMnb(array $days): void
    {
        $inner = '<MNBExchangeRates>'.implode('', $days).'</MNBExchangeRates>';
        $escaped = htmlspecialchars($inner, ENT_XML1);

        Http::fake([self::URL => Http::response(
            '<?xml version="1.0" encoding="utf-8"?>'
            .'<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            .'<soap:Body><GetExchangeRatesResponse xmlns="http://www.mnb.hu/webservices/">'
            ."<GetExchangeRatesResult>{$escaped}</GetExchangeRatesResult>"
            .'</GetExchangeRatesResponse></soap:Body></soap:Envelope>',
            200,
            ['Content-Type' => 'text/xml; charset=utf-8'],
        )]);
    }

    private function rates(): ExchangeRates
    {
        return app(ExchangeRates::class);
    }

    public function test_parses_rate_with_decimal_comma_and_caches_it(): void
    {
        $this->fakeMnb(['<Day date="2027-01-08"><Rate unit="1" curr="EUR">392,15</Rate></Day>']);
        $date = CarbonImmutable::parse('2027-01-08');

        $this->assertSame('392.150000', $this->rates()->hufPerUnit('EUR', $date));
        $this->assertSame('392.150000', $this->rates()->hufPerUnit('EUR', $date));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::URL
            && $request->hasHeader('SOAPAction', '"http://www.mnb.hu/webservices/MNBArfolyamServiceSoap/GetExchangeRates"')
            && str_contains($request->body(), '<startDate>2026-12-29</startDate>')
            && str_contains($request->body(), '<endDate>2027-01-08</endDate>')
            && str_contains($request->body(), '<currencyNames>EUR</currencyNames>'));
        $this->assertSame(1, ExchangeRate::count());
    }

    public function test_weekend_uses_last_bank_day(): void
    {
        $this->fakeMnb(['<Day date="2027-01-08"><Rate unit="1" curr="EUR">392,15</Rate></Day>']);

        $this->assertSame('392.150000', $this->rates()->hufPerUnit('EUR', CarbonImmutable::parse('2027-01-10')));
    }

    public function test_unit_100_is_divided(): void
    {
        $this->fakeMnb(['<Day date="2027-01-08"><Rate unit="100" curr="JPY">250,00</Rate></Day>']);

        $this->assertSame('2.500000', $this->rates()->hufPerUnit('JPY', CarbonImmutable::parse('2027-01-08')));
    }

    public function test_huf_needs_no_lookup(): void
    {
        Http::fake();

        $this->assertSame('1', $this->rates()->hufPerUnit('HUF', CarbonImmutable::parse('2027-01-08')));
        Http::assertNothingSent();
    }

    public function test_stores_every_returned_rate_and_overlapping_fetches_are_idempotent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-15 12:00', 'Europe/Budapest'));
        $this->fakeMnb([
            '<Day date="2027-01-07"><Rate unit="1" curr="EUR">391,00</Rate><Rate unit="1" curr="USD">370,50</Rate></Day>',
            '<Day date="2027-01-08"><Rate unit="1" curr="EUR">392,15</Rate></Day>',
        ]);

        $this->assertSame('392.150000', $this->rates()->hufPerUnit('EUR', CarbonImmutable::parse('2027-01-08')));
        $this->assertSame('370.500000', $this->rates()->hufPerUnit('USD', CarbonImmutable::parse('2027-01-08')));
        $this->assertSame(3, ExchangeRate::count());

        // A date beyond the 10-day window forces a second fetch that returns the same rows.
        try {
            $this->rates()->hufPerUnit('EUR', CarbonImmutable::parse('2027-01-30'));
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('No MNB rate for EUR on 2027-01-30', $e->getMessage());
        }

        Http::assertSentCount(2);
        $this->assertSame(3, ExchangeRate::count());
    }

    public function test_missing_rate_throws_without_leaking_the_body(): void
    {
        $this->fakeMnb([]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No MNB rate for CHF on 2027-01-08');

        $this->rates()->hufPerUnit('CHF', CarbonImmutable::parse('2027-01-08'));
    }

    public function test_http_error_throws_without_the_response_body(): void
    {
        Http::fake([self::URL => Http::response('SECRET-BODY', 500)]);

        try {
            $this->rates()->hufPerUnit('EUR', CarbonImmutable::parse('2027-01-08'));
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('EUR', $e->getMessage());
            $this->assertStringContainsString('2027-01-08', $e->getMessage());
            $this->assertStringNotContainsString('SECRET-BODY', $e->getMessage());
        }
    }

    public function test_stale_stored_rate_does_not_shadow_the_booking_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-20 12:00', 'Europe/Budapest'));
        ExchangeRate::create(['rate_on' => '2027-01-08', 'currency' => 'EUR', 'huf_per_unit' => '392.150000']);
        $this->fakeMnb(['<Day date="2027-01-12"><Rate unit="1" curr="EUR">395,10</Rate></Day>']);

        $this->assertSame('395.100000', $this->rates()->hufPerUnit('EUR', CarbonImmutable::parse('2027-01-12')));
        Http::assertSentCount(1);
    }

    public function test_past_weekend_is_fetched_once_then_marked_complete(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00', 'Europe/Budapest'));
        $this->fakeMnb(['<Day date="2027-01-08"><Rate unit="1" curr="EUR">392,15</Rate></Day>']);
        $sunday = CarbonImmutable::parse('2027-01-10');

        $this->assertSame('392.150000', $this->rates()->hufPerUnit('EUR', $sunday));
        $this->assertSame('392.150000', $this->rates()->hufPerUnit('EUR', $sunday));

        Http::assertSentCount(1);
    }

    public function test_today_is_never_marked_complete(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-12 09:00', 'Europe/Budapest'));
        $this->fakeMnb(['<Day date="2027-01-11"><Rate unit="1" curr="EUR">394,00</Rate></Day>']);
        $today = CarbonImmutable::parse('2027-01-12');

        $this->assertSame('394.000000', $this->rates()->hufPerUnit('EUR', $today));
        $this->assertSame('394.000000', $this->rates()->hufPerUnit('EUR', $today));

        Http::assertSentCount(2);
    }
}
