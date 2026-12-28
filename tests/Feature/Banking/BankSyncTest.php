<?php

namespace Tests\Feature\Banking;

use App\Banking\BankSync;
use App\Enums\ConnectionStatus;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\User;
use App\Rates\ExchangeRates;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Concerns\FakesEnableBanking;
use Tests\TestCase;

class BankSyncTest extends TestCase
{
    use FakesEnableBanking;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ExchangeRates::class, new class implements ExchangeRates
        {
            public function hufPerUnit(string $currency, CarbonImmutable $date): string
            {
                return match ($currency) {
                    'HUF' => '1',
                    'EUR' => '400',
                    default => throw new RuntimeException('No rate.'),
                };
            }
        });
    }

    /** @return array<string, mixed> */
    private function raw(string $ref, string $date, string $currency = 'HUF', string $amount = '100.00'): array
    {
        return [
            'entry_reference' => $ref,
            'transaction_amount' => ['amount' => $amount, 'currency' => $currency],
            'credit_debit_indicator' => 'DBIT',
            'booking_date' => $date,
            'creditor' => ['name' => 'Shop'],
            'remittance_information' => ['x'],
        ];
    }

    /** @param array<string, mixed> $responses */
    private function fakeTransactions(array $responses): void
    {
        $fakes = [];
        foreach ($responses as $uid => $response) {
            $fakes["api.enablebanking.com/accounts/{$uid}/transactions*"] = $response;
        }
        Http::fake($fakes);
    }

    /** @return array{0: BankConnection, 1: Account} */
    private function connectionWithAccount(string $uid, array $account = []): array
    {
        $connection = BankConnection::factory()->create(['user_id' => User::factory()->create()]);
        $acct = Account::factory()->create($account + [
            'user_id' => $connection->user_id,
            'bank_connection_id' => $connection->id,
            'provider_uid' => $uid,
        ]);

        return [$connection, $acct];
    }

    private function dateFromOf(string $uid): ?string
    {
        $request = Http::recorded()->map(fn (array $pair): Request => $pair[0])
            ->first(fn (Request $r): bool => str_contains($r->url(), "/accounts/{$uid}/transactions"));

        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['date_from'] ?? null;
    }

    private function sync(BankConnection $connection): void
    {
        $this->app->make(BankSync::class)->syncConnection($connection, now()->toImmutable());
    }

    public function test_first_sync_asks_a_year_back_and_sets_cutoff(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
        [$connection, $account] = $this->connectionWithAccount('uid-1');
        $this->fakeTransactions(['uid-1' => Http::response(['transactions' => [
            $this->raw('a', '2026-03-05'),
            $this->raw('b', '2026-02-01'),
        ]])]);

        $this->sync($connection);

        $this->assertSame('2026-01-10', $this->dateFromOf('uid-1'));
        $account->refresh();
        $this->assertSame('2027-01-10', $account->last_synced_on->toDateString());
        $this->assertSame('2026-02-01', $account->history_cutoff_on->toDateString());
        $this->assertSame(2, $account->transactions()->count());

        $connection->refresh();
        $this->assertSame(0, $connection->consecutive_failures);
        $this->assertNull($connection->last_error);
        $this->assertNotNull($connection->last_synced_at);
    }

    public function test_first_sync_with_empty_batch_cutoff_is_today_in_budapest(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 23:30:00', 'UTC')); // already 11th in Budapest
        [$connection, $account] = $this->connectionWithAccount('uid-1');
        $this->fakeTransactions(['uid-1' => Http::response(['transactions' => []])]);

        $this->sync($connection);

        $this->assertSame('2026-01-11', $this->dateFromOf('uid-1'));
        $this->assertSame('2027-01-11', $account->refresh()->history_cutoff_on->toDateString());
    }

    public function test_next_sync_overlaps_seven_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-12 06:00:00', 'UTC'));
        [$connection, $account] = $this->connectionWithAccount('uid-1', [
            'last_synced_on' => '2027-01-10',
            'history_cutoff_on' => '2026-02-01',
        ]);
        $this->fakeTransactions(['uid-1' => Http::response(['transactions' => [$this->raw('z', '2026-01-01')]])]);

        $this->sync($connection);

        $this->assertSame('2027-01-03', $this->dateFromOf('uid-1'));
        $account->refresh();
        $this->assertSame('2027-01-12', $account->last_synced_on->toDateString());
        $this->assertSame('2026-02-01', $account->history_cutoff_on->toDateString());
    }

    public function test_untracked_accounts_and_accounts_without_uid_are_skipped(): void
    {
        [$connection] = $this->connectionWithAccount('uid-1', ['is_tracked' => false]);
        Account::factory()->create([
            'user_id' => $connection->user_id,
            'bank_connection_id' => $connection->id,
            'provider_uid' => null,
        ]);
        Http::fake();

        $this->sync($connection);

        Http::assertNothingSent();
        $this->assertNotNull($connection->refresh()->last_synced_at);
    }

    public function test_failing_connection_does_not_stop_others(): void
    {
        Log::spy();
        [$a] = $this->connectionWithAccount('uid-a');
        [$b, $accountB] = $this->connectionWithAccount('uid-b');
        $this->fakeTransactions([
            'uid-a' => Http::response(['error' => 'ASPSP_ERROR'], 400),
            'uid-b' => Http::response(['transactions' => [$this->raw('x', '2027-01-01')]]),
        ]);

        $this->sync($a);
        $this->sync($b);

        $a->refresh();
        $this->assertSame(1, $a->consecutive_failures);
        $this->assertSame('ASPSP_ERROR', $a->last_error);
        $this->assertSame(ConnectionStatus::Active, $a->status);
        $this->assertSame(1, $accountB->transactions()->count());
        $this->assertSame(0, $b->refresh()->consecutive_failures);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_gone_session_marks_connection_expired(): void
    {
        Log::spy();
        [$connection, $account] = $this->connectionWithAccount('uid-1');
        [, $second] = [null, Account::factory()->create([
            'user_id' => $connection->user_id,
            'bank_connection_id' => $connection->id,
            'provider_uid' => 'uid-2',
        ])];
        $this->fakeTransactions([
            'uid-1' => Http::response(['error' => 'EXPIRED_SESSION'], 401),
            'uid-2' => Http::response(['transactions' => [$this->raw('x', '2027-01-01')]]),
        ]);

        $this->sync($connection);

        $connection->refresh();
        $this->assertSame(ConnectionStatus::Expired, $connection->status);
        $this->assertSame(0, $connection->consecutive_failures);
        $this->assertNull($account->refresh()->last_synced_on);
        $this->assertSame(0, $second->transactions()->count());
    }

    public function test_conversion_failure_inserts_nothing_for_that_account_and_others_still_sync(): void
    {
        Log::spy();
        [$connection, $bad] = $this->connectionWithAccount('uid-bad');
        $good = Account::factory()->create([
            'user_id' => $connection->user_id,
            'bank_connection_id' => $connection->id,
            'provider_uid' => 'uid-good',
        ]);
        $this->fakeTransactions([
            'uid-bad' => Http::response(['transactions' => [
                $this->raw('1', '2027-01-01', 'EUR'),
                $this->raw('2', '2027-01-01', 'XXX'),
            ]]),
            'uid-good' => Http::response(['transactions' => [$this->raw('3', '2027-01-01')]]),
        ]);

        $this->sync($connection);

        $this->assertSame(0, $bad->transactions()->count());
        $this->assertNull($bad->refresh()->last_synced_on);
        $this->assertNull($bad->history_cutoff_on);
        $this->assertSame(1, $good->transactions()->count());
        $this->assertNotNull($good->refresh()->last_synced_on);

        $connection->refresh();
        $this->assertSame(1, $connection->consecutive_failures);
        $this->assertSame('RuntimeException', $connection->last_error);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_sync_command_syncs_active_connections_and_prints_only_counts(): void
    {
        [$active, $account] = $this->connectionWithAccount('uid-1');
        [$expired, $expiredAccount] = $this->connectionWithAccount('uid-2');
        $expired->update(['status' => ConnectionStatus::Expired]);
        $this->fakeTransactions([
            'uid-1' => Http::response(['transactions' => [$this->raw('a', '2027-01-01')]]),
            'uid-2' => Http::response(['transactions' => [$this->raw('b', '2027-01-01')]]),
        ]);

        $this->artisan('budget:sync')
            ->expectsOutputToContain('1 kapcsolat, 1 új tétel, 0 hiba')
            ->doesntExpectOutputToContain('Shop')
            ->assertSuccessful();

        $this->assertSame(1, $account->transactions()->count());
        $this->assertSame(0, $expiredAccount->transactions()->count());
    }

    public function test_sync_command_with_connection_option_skips_inactive_connection(): void
    {
        [$expired] = $this->connectionWithAccount('uid-2');
        $expired->update(['status' => ConnectionStatus::Expired]);
        Http::fake();

        $this->artisan('budget:sync', ['--connection' => $expired->id])->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_sync_command_counts_failures(): void
    {
        $this->connectionWithAccount('uid-1');
        $this->fakeTransactions(['uid-1' => Http::response(['error' => 'ASPSP_ERROR'], 400)]);

        $this->artisan('budget:sync')->expectsOutputToContain('1 kapcsolat, 0 új tétel, 1 hiba')->assertSuccessful();
    }

    public function test_sync_command_is_scheduled_twice_daily_in_budapest_time(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($e): bool => str_contains($e->command, 'budget:sync'));

        $this->assertNotNull($event);
        $this->assertSame('0 6,18 * * *', $event->expression);
        $this->assertSame('Europe/Budapest', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }
}
