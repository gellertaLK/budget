<?php

namespace App\Banking;

use Carbon\CarbonImmutable;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use LogicException;

/**
 * Thin client for the Enable Banking API. No persistence; callers handle storage.
 *
 * Failures (non-2xx, or a connection failure that survives the retries) surface as
 * EnableBankingException; a missing app id or key file is a LogicException.
 */
final class EnableBankingClient
{
    private const TIMEOUT_SECONDS = 30;

    private const ATTEMPTS = 3;

    private const RETRY_SLEEP_MS = 2000;

    private const MAX_TRANSACTION_PAGES = 100;

    public function jwt(): string
    {
        $appId = config('services.enablebanking.app_id');
        if (! is_string($appId) || $appId === '') {
            throw new LogicException('Config services.enablebanking.app_id (ENABLE_BANKING_APP_ID) is not set.');
        }

        $keyPath = config('services.enablebanking.key_path');
        if (! is_string($keyPath) || $keyPath === '' || ! is_file($keyPath) || ! is_readable($keyPath)) {
            throw new LogicException('Config services.enablebanking.key_path (ENABLE_BANKING_KEY_PATH) does not point to a readable key file.');
        }

        $key = file_get_contents($keyPath);
        if ($key === false || $key === '') {
            throw new LogicException('Config services.enablebanking.key_path (ENABLE_BANKING_KEY_PATH) points to an empty or unreadable key file.');
        }

        $now = CarbonImmutable::now()->getTimestamp();

        return JWT::encode([
            'iss' => 'enablebanking.com',
            'aud' => 'api.enablebanking.com',
            'iat' => $now,
            'exp' => $now + 3600,
        ], $key, 'RS256', $appId);
    }

    /** @return list<AspspData> */
    public function aspsps(string $country): array
    {
        $body = $this->send('GET', '/aspsps', ['country' => $country, 'psu_type' => 'personal', 'service' => 'AIS']);

        return array_values(array_map(
            fn (array $item): AspspData => new AspspData(
                name: (string) $item['name'],
                country: (string) $item['country'],
                maximumConsentValiditySeconds: (int) ($item['maximum_consent_validity'] ?? 0),
                beta: (bool) ($item['beta'] ?? false),
            ),
            $body['aspsps'] ?? [],
        ));
    }

    public function startAuthorization(AspspData $aspsp, CarbonImmutable $validUntil, string $state, string $redirectUrl): string
    {
        $body = $this->send('POST', '/auth', json: [
            'access' => ['valid_until' => $validUntil->utc()->format('Y-m-d\TH:i:sP')],
            'aspsp' => ['name' => $aspsp->name, 'country' => $aspsp->country],
            'state' => $state,
            'redirect_url' => $redirectUrl,
            'psu_type' => 'personal',
        ]);

        return (string) $body['url'];
    }

    public function createSession(string $code): SessionData
    {
        $body = $this->send('POST', '/sessions', json: ['code' => $code]);

        return new SessionData(
            sessionId: (string) $body['session_id'],
            validUntil: CarbonImmutable::parse($body['access']['valid_until']),
            accounts: array_values(array_map($this->mapAccount(...), $body['accounts'] ?? [])),
        );
    }

    public function sessionStatus(string $sessionId): string
    {
        $body = $this->send('GET', '/sessions/'.rawurlencode($sessionId));

        return (string) $body['status'];
    }

    /** @return list<BankTransactionData> */
    public function bookedTransactions(string $accountUid, CarbonImmutable $from): array
    {
        $items = [];
        $continuationKey = null;
        $seenKeys = [];

        for ($page = 1; $page <= self::MAX_TRANSACTION_PAGES; $page++) {
            $query = ['date_from' => $from->format('Y-m-d'), 'transaction_status' => 'BOOK'];
            if ($continuationKey !== null) {
                $query['continuation_key'] = $continuationKey;
            }

            $body = $this->send('GET', '/accounts/'.rawurlencode($accountUid).'/transactions', $query);

            foreach ($body['transactions'] ?? [] as $raw) {
                $items[] = $this->mapTransaction($raw);
            }

            $continuationKey = $body['continuation_key'] ?? null;
            if ($continuationKey === null || $continuationKey === '') {
                return $items;
            }

            if (isset($seenKeys[$continuationKey])) {
                throw new EnableBankingException(0, 'PAGINATION_LOOP', 'Transactions pagination repeated a continuation key.');
            }
            $seenKeys[$continuationKey] = true;
        }

        throw new EnableBankingException(0, 'PAGINATION_LIMIT', 'Transactions pagination exceeded '.self::MAX_TRANSACTION_PAGES.' pages.');
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $query = [], ?array $json = null): array
    {
        $request = $this->request();

        try {
            $response = match ($method) {
                'GET' => $request->get($path, $query),
                default => $request->send($method, $path, ['json' => $json ?? []]),
            };
        } catch (ConnectionException) {
            throw new EnableBankingException(0, null, "Enable Banking {$method} {$path} failed: connection error.");
        }

        if (! $response->successful()) {
            throw $this->failure($method, $path, $response);
        }

        return $response->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->jwt())
            ->baseUrl((string) config('services.enablebanking.base_url'))
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS)
            ->retry(
                self::ATTEMPTS,
                self::RETRY_SLEEP_MS,
                fn (\Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()),
                throw: false,
            );
    }

    private function failure(string $method, string $path, Response $response): EnableBankingException
    {
        $error = $response->json('error');
        $code = is_string($error) ? $error : null;

        return new EnableBankingException(
            $response->status(),
            $code,
            "Enable Banking {$method} {$path} failed with HTTP {$response->status()}".($code !== null ? " ({$code})" : '').'.',
        );
    }

    /** @param array<string, mixed> $raw */
    private function mapAccount(array $raw): BankAccountData
    {
        return new BankAccountData(
            uid: (string) $raw['uid'],
            identificationHash: (string) $raw['identification_hash'],
            iban: $raw['account_id']['iban'] ?? null,
            // `name` is the account holder's name; the account's own label is `details`, then `product`.
            name: $raw['details'] ?? $raw['product'] ?? null,
            currency: (string) ($raw['currency'] ?? ''),
        );
    }

    /** @param array<string, mixed> $raw */
    private function mapTransaction(array $raw): BankTransactionData
    {
        $isDebit = ($raw['credit_debit_indicator'] ?? null) === 'DBIT';
        $party = $isDebit ? 'creditor' : 'debtor';

        return new BankTransactionData(
            entryReference: $raw['entry_reference'] ?? null,
            amount: (string) $raw['transaction_amount']['amount'],
            currency: (string) $raw['transaction_amount']['currency'],
            isDebit: $isDebit,
            bookingDate: $raw['booking_date'] ?? null,
            valueDate: $raw['value_date'] ?? null,
            transactionDate: $raw['transaction_date'] ?? null,
            counterpartyName: $raw[$party]['name'] ?? null,
            counterpartyIban: $raw[$party.'_account']['iban'] ?? null,
            description: implode(' ', $raw['remittance_information'] ?? []),
            merchantCategoryCode: $raw['merchant_category_code'] ?? null,
        );
    }
}
