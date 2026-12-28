<?php

namespace App\Banking;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The banks a user may link: every Hungarian bank, plus Revolut from Lithuania when the Hungarian list lacks it.
 * Cached for a day; a failed lookup is never cached.
 */
final class BankCatalog
{
    private const CACHE_KEY = 'banking.catalog';

    public function __construct(private readonly EnableBankingClient $client) {}

    /**
     * @return list<AspspData>
     *
     * @throws EnableBankingException|LogicException
     */
    public function all(): array
    {
        // Plain scalar arrays: the cache store does not allow unserializing objects.
        $rows = Cache::remember(self::CACHE_KEY, now()->addDay(), function (): array {
            $banks = $this->client->aspsps('HU');

            // Enable Banking may list Revolut under Hungary too; then the Lithuanian entry would be a duplicate.
            if (! in_array('Revolut', array_map(fn (AspspData $a) => $a->name, $banks), true)) {
                $banks = [...$banks, ...array_filter(
                    $this->client->aspsps('LT'),
                    fn (AspspData $aspsp) => $aspsp->name === 'Revolut',
                )];
            }
            usort($banks, fn (AspspData $a, AspspData $b) => strcasecmp($a->name, $b->name));

            return array_map(fn (AspspData $a) => [
                'name' => $a->name,
                'country' => $a->country,
                'max_validity' => $a->maximumConsentValiditySeconds,
                'beta' => $a->beta,
            ], $banks);
        });

        return array_map(
            fn (array $row) => new AspspData($row['name'], $row['country'], $row['max_validity'], $row['beta']),
            $rows,
        );
    }

    /**
     * The list, or null when Enable Banking is not configured or not reachable.
     *
     * @return list<AspspData>|null
     */
    public function tryAll(): ?array
    {
        try {
            return $this->all();
        } catch (LogicException|EnableBankingException $e) {
            Log::warning('Bank list unavailable', [
                'exception' => $e::class,
                'error_code' => $e instanceof EnableBankingException ? $e->errorCode : null,
            ]);

            return null;
        }
    }

    public function find(string $name, string $country): ?AspspData
    {
        foreach ($this->tryAll() ?? [] as $aspsp) {
            if ($aspsp->name === $name && $aspsp->country === $country) {
                return $aspsp;
            }
        }

        return null;
    }
}
