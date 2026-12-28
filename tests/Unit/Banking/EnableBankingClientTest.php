<?php

namespace Tests\Unit\Banking;

use App\Banking\AspspData;
use App\Banking\EnableBankingClient;
use App\Banking\EnableBankingException;
use Carbon\CarbonImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use LogicException;
use stdClass;
use Tests\Concerns\FakesEnableBanking;
use Tests\TestCase;

class EnableBankingClientTest extends TestCase
{
    use FakesEnableBanking;

    private function client(): EnableBankingClient
    {
        return new EnableBankingClient;
    }

    /** @return array{0: stdClass, 1: stdClass} */
    private function decode(string $jwt): array
    {
        $header = new stdClass;
        JWT::$timestamp = CarbonImmutable::now()->getTimestamp(); // firebase/php-jwt ignores travelTo()
        try {
            $claims = JWT::decode($jwt, new Key($this->enableBankingPublicKey, 'RS256'), $header);
        } finally {
            JWT::$timestamp = null;
        }

        return [$header, $claims];
    }

    public function test_jwt_is_rs256_with_app_id_kid_and_fixed_claims(): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        [$header, $claims] = $this->decode($this->client()->jwt());
        $this->assertSame(['RS256', 'test-app-id'], [$header->alg, $header->kid]);
        $this->assertSame(['enablebanking.com', 'api.enablebanking.com'], [$claims->iss, $claims->aud]);
        $this->assertSame(3600, $claims->exp - $claims->iat);
    }

    public function test_missing_app_id_or_key_throws_logic_exception(): void
    {
        config(['services.enablebanking.app_id' => null]);
        try {
            $this->client()->jwt();
            $this->fail('Expected LogicException.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('services.enablebanking.app_id', $e->getMessage());
        }

        config(['services.enablebanking.app_id' => 'x', 'services.enablebanking.key_path' => $this->enableBankingKeyPath.'.missing']);
        try {
            $this->client()->jwt();
            $this->fail('Expected LogicException.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('services.enablebanking.key_path', $e->getMessage());
        }
    }

    public function test_booked_transactions_follow_continuation_and_map_fields(): void
    {
        Http::fakeSequence('api.enablebanking.com/accounts/*')
            ->push(['transactions' => [['entry_reference' => 'R1', 'transaction_amount' => ['currency' => 'HUF', 'amount' => '1234.50'], 'credit_debit_indicator' => 'DBIT', 'status' => 'BOOK', 'booking_date' => '2027-01-08', 'transaction_date' => '2027-01-07', 'creditor' => ['name' => 'Teszt Bolt'], 'remittance_information' => ['Vasarlas', 'Kartya']]], 'continuation_key' => 'K2'])
            ->push(['transactions' => [['transaction_amount' => ['currency' => 'HUF', 'amount' => '500'], 'credit_debit_indicator' => 'CRDT', 'status' => 'BOOK', 'booking_date' => '2027-01-09', 'debtor' => ['name' => 'Valaki'], 'debtor_account' => ['iban' => 'HU00 1111']]], 'continuation_key' => null]);
        $items = $this->client()->bookedTransactions('uid-1', CarbonImmutable::parse('2027-01-01'));
        $this->assertCount(2, $items);
        $this->assertTrue($items[0]->isDebit);
        $this->assertSame(['1234.50', 'Teszt Bolt', 'Vasarlas Kartya', '2027-01-07'], [$items[0]->amount, $items[0]->counterpartyName, $items[0]->description, $items[0]->transactionDate]);
        $this->assertSame(['Valaki', 'HU00 1111', null], [$items[1]->counterpartyName, $items[1]->counterpartyIban, $items[1]->entryReference]);
        $this->assertFalse($items[1]->isDebit);
        $this->assertSame('', $items[1]->description);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'date_from=2027-01-01') && str_contains($r->url(), 'transaction_status=BOOK'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'continuation_key=K2'));
    }

    public function test_repeated_continuation_key_aborts_instead_of_looping(): void
    {
        Http::fake(['api.enablebanking.com/accounts/*' => Http::response(['transactions' => [], 'continuation_key' => 'SAME'])]);

        try {
            $this->client()->bookedTransactions('uid-1', CarbonImmutable::parse('2027-01-01'));
            $this->fail('Expected EnableBankingException.');
        } catch (EnableBankingException $e) {
            $this->assertSame('PAGINATION_LOOP', $e->errorCode);
            $this->assertFalse($e->isShorterWindowRetryable());
        }
    }

    public function test_page_cap_throws_pagination_limit(): void
    {
        $n = 0;
        Http::fake(['api.enablebanking.com/accounts/*' => function () use (&$n) {
            return Http::response(['transactions' => [], 'continuation_key' => 'K'.(++$n)]);
        }]);

        try {
            $this->client()->bookedTransactions('uid-1', CarbonImmutable::parse('2027-01-01'));
            $this->fail('Expected EnableBankingException.');
        } catch (EnableBankingException $e) {
            $this->assertSame('PAGINATION_LIMIT', $e->errorCode);
            $this->assertTrue($e->isShorterWindowRetryable());
            $this->assertSame(100, $n);
        }
    }

    public function test_create_session_maps_accounts(): void
    {
        Http::fake(['api.enablebanking.com/sessions' => Http::response([
            'session_id' => 'sess-1',
            'access' => ['valid_until' => '2027-06-01T10:00:00.000000+00:00'],
            'accounts' => [
                ['uid' => 'uid-1', 'identification_hash' => 'hash-1', 'account_id' => ['iban' => 'HU00 1111'], 'name' => 'Teszt Elek', 'details' => 'Folyószámla', 'product' => 'Lakossági számla', 'currency' => 'HUF'],
                ['uid' => 'uid-2', 'identification_hash' => 'hash-2', 'name' => 'Teszt Elek', 'currency' => 'EUR'],
                ['uid' => 'uid-3', 'identification_hash' => 'hash-3', 'product' => 'Lakossági számla', 'currency' => 'EUR'],
            ],
        ])]);

        $session = $this->client()->createSession('code-1');

        $this->assertSame('sess-1', $session->sessionId);
        $this->assertTrue($session->validUntil->equalTo(CarbonImmutable::parse('2027-06-01 10:00:00 UTC')));
        $this->assertCount(3, $session->accounts);
        $this->assertSame(['uid-1', 'hash-1', 'HU00 1111', 'Folyószámla', 'HUF'], [$session->accounts[0]->uid, $session->accounts[0]->identificationHash, $session->accounts[0]->iban, $session->accounts[0]->name, $session->accounts[0]->currency]);
        $this->assertSame([null, null], [$session->accounts[1]->iban, $session->accounts[1]->name]); // the holder's name is never used
        $this->assertSame('Lakossági számla', $session->accounts[2]->name);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['code'] === 'code-1');
    }

    public function test_start_authorization_posts_access_aspsp_state_redirect(): void
    {
        Http::fake(['api.enablebanking.com/auth' => Http::response(['url' => 'https://bank.example/auth', 'authorization_id' => 'a'])]);

        $url = $this->client()->startAuthorization(
            new AspspData('Teszt Bank', 'HU', 15552000, false),
            CarbonImmutable::parse('2027-06-01 12:00:00', 'Europe/Budapest'),
            'state-1',
            'https://budget.test/callback',
        );

        $this->assertSame('https://bank.example/auth', $url);
        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r['access']['valid_until'] === '2027-06-01T10:00:00+00:00'
            && $r['aspsp'] === ['name' => 'Teszt Bank', 'country' => 'HU']
            && $r['state'] === 'state-1'
            && $r['redirect_url'] === 'https://budget.test/callback'
            && $r['psu_type'] === 'personal');
    }

    public function test_session_status_returns_status(): void
    {
        Http::fake(['api.enablebanking.com/sessions/sess-1' => Http::response(['status' => 'AUTHORIZED'])]);

        $this->assertSame('AUTHORIZED', $this->client()->sessionStatus('sess-1'));
    }

    public function test_expired_session_error_is_recognised(): void
    {
        Http::fake(['api.enablebanking.com/*' => Http::response(['error' => 'EXPIRED_SESSION', 'message' => 'Teszt Bolt secret-detail'], 401)]);

        try {
            $this->client()->bookedTransactions('uid-1', CarbonImmutable::parse('2027-01-01'));
            $this->fail('Expected EnableBankingException.');
        } catch (EnableBankingException $e) {
            $this->assertSame(401, $e->httpStatus);
            $this->assertSame('EXPIRED_SESSION', $e->errorCode);
            $this->assertTrue($e->isSessionGone());
            $this->assertStringNotContainsString('secret-detail', $e->getMessage());
            $this->assertStringNotContainsString('Teszt Bolt', $e->getMessage());
        }
    }

    public function test_other_error_is_not_session_gone(): void
    {
        Http::fake(['api.enablebanking.com/*' => Http::response(['error' => 'RATE_LIMIT_EXCEEDED'], 429)]);

        try {
            $this->client()->sessionStatus('sess-1');
            $this->fail('Expected EnableBankingException.');
        } catch (EnableBankingException $e) {
            $this->assertFalse($e->isSessionGone());
            $this->assertSame(429, $e->httpStatus);
        }
    }

    public function test_aspsps_maps_max_consent_validity(): void
    {
        Http::fake(['api.enablebanking.com/aspsps*' => Http::response(['aspsps' => [
            ['name' => 'Teszt Bank', 'country' => 'HU', 'maximum_consent_validity' => 15552000, 'beta' => true],
        ]])]);

        $list = $this->client()->aspsps('HU');

        $this->assertCount(1, $list);
        $this->assertSame(['Teszt Bank', 'HU', 15552000, true], [$list[0]->name, $list[0]->country, $list[0]->maximumConsentValiditySeconds, $list[0]->beta]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'country=HU') && str_contains($r->url(), 'psu_type=personal') && str_contains($r->url(), 'service=AIS'));
    }

    public function test_server_errors_are_retried_and_client_errors_are_not(): void
    {
        Sleep::fake();
        Http::fake(['api.enablebanking.com/sessions/sess-1' => Http::sequence()
            ->push(['error' => 'BOOM'], 503)
            ->push(['error' => 'BOOM'], 500)
            ->push(['status' => 'AUTHORIZED'])]);

        $this->assertSame('AUTHORIZED', $this->client()->sessionStatus('sess-1'));
        Http::assertSentCount(3);
        Sleep::assertSleptTimes(2);
        Sleep::assertSequence([Sleep::for(2000)->milliseconds(), Sleep::for(2000)->milliseconds()]);

        Http::fake(['api.enablebanking.com/sessions/sess-2' => Http::response(['error' => 'WRONG_SESSION_STATUS'], 400)]);
        try {
            $this->client()->sessionStatus('sess-2');
            $this->fail('Expected EnableBankingException.');
        } catch (EnableBankingException $e) {
            $this->assertSame(400, $e->httpStatus);
        }
        Http::assertSentCount(1);
    }

    public function test_persistent_server_error_gives_up_after_three_attempts(): void
    {
        Sleep::fake();
        Http::fake(['api.enablebanking.com/*' => Http::response(['error' => 'BOOM'], 502)]);

        try {
            $this->client()->sessionStatus('sess-1');
            $this->fail('Expected EnableBankingException.');
        } catch (EnableBankingException $e) {
            $this->assertSame(502, $e->httpStatus);
        }
        Http::assertSentCount(3);
    }
}
