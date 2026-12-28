<?php

namespace App\Rates;

use App\Models\ExchangeRate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

class MnbExchangeRates implements ExchangeRates
{
    // The MNB service answers SOAP POSTs on plain http only; https POST returns 404 (checked live).
    private const ENDPOINT = 'http://www.mnb.hu/arfolyamok.asmx';

    private const NAMESPACE = 'http://www.mnb.hu/webservices/';

    private const WINDOW_DAYS = 10;

    public function hufPerUnit(string $currency, CarbonImmutable $date): string
    {
        $currency = strtoupper($currency);

        if ($currency === 'HUF') {
            return '1';
        }

        $exact = $this->stored($currency, $date, exact: true);

        if ($exact !== null) {
            return $exact;
        }

        $marker = 'mnb-rates:complete:'.$date->format('Y-m-d');

        if (! Cache::get($marker, false)) {
            $this->fetchAndStore($currency, $date);

            // Today's fixing may not be published yet, so only past days count as complete.
            if ($date->lt(CarbonImmutable::now('Europe/Budapest')->startOfDay())) {
                Cache::forever($marker, true);
            }
        }

        $rate = $this->stored($currency, $date);

        if ($rate === null) {
            throw new RuntimeException("No MNB rate for {$currency} on {$date->toDateString()}");
        }

        return $rate;
    }

    private function stored(string $currency, CarbonImmutable $date, bool $exact = false): ?string
    {
        $row = ExchangeRate::query()
            ->where('currency', $currency)
            ->whereDate('rate_on', '<=', $date->toDateString())
            ->whereDate('rate_on', '>=', $exact ? $date->toDateString() : $date->subDays(self::WINDOW_DAYS)->toDateString())
            ->orderByDesc('rate_on')
            ->first();

        return $row === null ? null : $row->huf_per_unit;
    }

    private function fetchAndStore(string $currency, CarbonImmutable $date): void
    {
        $failure = "MNB rate request failed for {$currency} on {$date->toDateString()}";

        try {
            $response = Http::timeout(30)
                ->withHeaders(['SOAPAction' => '"'.self::NAMESPACE.'MNBArfolyamServiceSoap/GetExchangeRates"'])
                ->withBody($this->envelope($currency, $date), 'text/xml; charset=utf-8')
                ->post(self::ENDPOINT);
        } catch (ConnectionException) {
            throw new RuntimeException($failure.' (connection error)');
        }

        if (! $response->successful()) {
            throw new RuntimeException($failure.' (HTTP '.$response->status().')');
        }

        try {
            $rows = $this->parse($response->body());
        } catch (Throwable) {
            throw new RuntimeException($failure.' (unreadable response)');
        }

        $now = now();

        foreach ($rows as $row) {
            ExchangeRate::query()->upsert(
                [$row + ['created_at' => $now, 'updated_at' => $now]],
                ['rate_on', 'currency'],
                ['huf_per_unit', 'updated_at'],
            );
        }
    }

    private function envelope(string $currency, CarbonImmutable $date): string
    {
        $start = $date->subDays(self::WINDOW_DAYS)->toDateString();
        $end = $date->toDateString();
        $namespace = self::NAMESPACE;

        return '<?xml version="1.0" encoding="utf-8"?>'
            .'<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            .'<soap:Body>'
            ."<GetExchangeRates xmlns=\"{$namespace}\">"
            ."<startDate>{$start}</startDate>"
            ."<endDate>{$end}</endDate>"
            .'<currencyNames>'.htmlspecialchars($currency, ENT_XML1).'</currencyNames>'
            .'</GetExchangeRates>'
            .'</soap:Body></soap:Envelope>';
    }

    /**
     * @return list<array{rate_on: string, currency: string, huf_per_unit: string}>
     */
    private function parse(string $soap): array
    {
        $envelope = new SimpleXMLElement($soap);
        $results = $envelope->xpath('//*[local-name()="GetExchangeRatesResult"]');

        if (! isset($results[0])) {
            throw new RuntimeException('Missing result');
        }

        $inner = trim((string) $results[0]);
        $rows = [];

        if ($inner === '') {
            return $rows;
        }

        foreach ((new SimpleXMLElement($inner))->Day as $day) {
            foreach ($day->Rate as $rate) {
                $unit = (string) $rate['unit'];
                $value = str_replace(',', '.', trim((string) $rate));

                if (! ctype_digit($unit) || (int) $unit === 0 || ! is_numeric($value)) {
                    continue;
                }

                $rows[] = [
                    'rate_on' => (string) $day['date'],
                    'currency' => strtoupper((string) $rate['curr']),
                    'huf_per_unit' => bcdiv($value, $unit, 6),
                ];
            }
        }

        return $rows;
    }
}
