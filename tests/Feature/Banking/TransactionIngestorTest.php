<?php

namespace Tests\Feature\Banking;

use App\Banking\BankTransactionData;
use App\Banking\TransactionIngestor;
use App\Models\Account;
use App\Models\User;
use App\Rates\ExchangeRates;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class TransactionIngestorTest extends TestCase
{
    use RefreshDatabase;

    private TransactionIngestor $ingestor;

    private Account $account;

    /** @var array<string, string> */
    private array $rates = ['HUF' => '1', 'EUR' => '400'];

    protected function setUp(): void
    {
        parent::setUp();

        $rates = &$this->rates;
        $this->app->instance(ExchangeRates::class, new class($rates) implements ExchangeRates
        {
            /** @param array<string, string> $rates */
            public function __construct(private array &$rates) {}

            public function hufPerUnit(string $currency, CarbonImmutable $date): string
            {
                return $this->rates[$currency] ?? throw new RuntimeException('No rate.');
            }
        });

        $this->ingestor = $this->app->make(TransactionIngestor::class);
        $this->account = Account::factory()->create(['user_id' => User::factory()->create()]);
    }

    private function item(
        ?string $entryReference = 'ref-1',
        string $amount = '10.00',
        string $currency = 'EUR',
        bool $isDebit = true,
        ?string $date = '2027-01-08',
        ?string $bookingDate = null,
        ?string $valueDate = null,
        ?string $counterparty = 'Bolt',
        ?string $iban = null,
        string $description = 'card payment',
    ): BankTransactionData {
        return new BankTransactionData(
            entryReference: $entryReference,
            amount: $amount,
            currency: $currency,
            isDebit: $isDebit,
            bookingDate: $bookingDate,
            valueDate: $valueDate,
            transactionDate: $date,
            counterpartyName: $counterparty,
            counterpartyIban: $iban,
            description: $description,
            merchantCategoryCode: null,
        );
    }

    public function test_debit_is_negative_and_huf_is_converted(): void
    {
        $this->assertSame(1, $this->ingestor->ingest($this->account, [$this->item()], now()->toImmutable()));

        $transaction = $this->account->transactions()->sole();
        $this->assertSame(-1000, $transaction->amount_minor);
        $this->assertSame(-400000, $transaction->amount_huf_minor);
        $this->assertSame('EUR', $transaction->currency);
        $this->assertSame('bank', $transaction->source->value);
        $this->assertSame('ref:ref-1', $transaction->dedup_key);

        $part = $transaction->parts()->sole();
        $this->assertSame(-400000, $part->amount_huf_minor);
        $this->assertNull($part->category_id);
        $this->assertFalse($part->is_hidden);
    }

    public function test_counterparty_key_is_stored(): void
    {
        $this->ingestor->ingest($this->account, [$this->item(counterparty: 'LIDL 0123 BUDAPEST')], now()->toImmutable());

        $this->assertSame('LIDL', $this->account->transactions()->sole()->counterparty_key);
    }

    public function test_sign_comes_only_from_the_indicator_even_for_a_signed_amount(): void
    {
        $this->ingestor->ingest($this->account, [
            $this->item(entryReference: 'd', amount: '-12.34', currency: 'HUF', isDebit: true),
            $this->item(entryReference: 'c', amount: '-12.34', currency: 'HUF', isDebit: false),
            $this->item(entryReference: 'p', amount: '+5.00', currency: 'HUF', isDebit: true),
        ], CarbonImmutable::now());

        $amounts = $this->account->transactions()->orderBy('id')->pluck('amount_minor')->all();
        $this->assertSame([-1234, 1234, -500], $amounts);
    }

    public function test_credit_is_positive(): void
    {
        $this->ingestor->ingest($this->account, [$this->item(amount: '12.34', isDebit: false)], now()->toImmutable());

        $transaction = $this->account->transactions()->sole();
        $this->assertSame(1234, $transaction->amount_minor);
        $this->assertSame(493600, $transaction->amount_huf_minor);
    }

    public function test_huf_amount_is_rounded_half_away_from_zero_in_both_directions(): void
    {
        $this->rates['EUR'] = '150.5';

        $this->ingestor->ingest($this->account, [
            $this->item(entryReference: 'debit', amount: '0.01', isDebit: true),
            $this->item(entryReference: 'credit', amount: '0.01', isDebit: false),
        ], now()->toImmutable());

        $this->assertSame(-151, $this->account->transactions()->where('entry_reference', 'debit')->sole()->amount_huf_minor);
        $this->assertSame(151, $this->account->transactions()->where('entry_reference', 'credit')->sole()->amount_huf_minor);
        $this->assertSame(-151, $this->account->transactions()->where('entry_reference', 'debit')->sole()->parts()->sole()->amount_huf_minor);
    }

    public function test_booked_on_prefers_transaction_date(): void
    {
        $this->ingestor->ingest($this->account, [
            $this->item(entryReference: 'a', date: '2027-01-05', bookingDate: '2027-01-06', valueDate: '2027-01-07'),
            $this->item(entryReference: 'b', date: null, bookingDate: '2027-01-06', valueDate: '2027-01-07'),
            $this->item(entryReference: 'c', date: null, bookingDate: null, valueDate: '2027-01-07'),
        ], now()->toImmutable());

        $booked = fn (string $ref): string => $this->account->transactions()->where('entry_reference', $ref)->sole()->booked_on->toDateString();
        $this->assertSame('2027-01-05', $booked('a'));
        $this->assertSame('2027-01-06', $booked('b'));
        $this->assertSame('2027-01-07', $booked('c'));
    }

    public function test_item_without_any_date_is_skipped_and_only_the_count_is_logged(): void
    {
        \Log::spy();

        $count = $this->ingestor->ingest($this->account, [
            $this->item(entryReference: 'nodate', date: null, counterparty: 'Secret Shop'),
            $this->item(entryReference: 'ok'),
        ], now()->toImmutable());

        $this->assertSame(1, $count);
        $this->assertSame(1, $this->account->transactions()->count());
        \Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context = []): bool => ! str_contains($message.json_encode($context), 'Secret')
            && ($context['account_id'] ?? null) === $this->account->id
            && ($context['skipped'] ?? null) === 1);
    }

    public function test_referenced_items_are_not_duplicated(): void
    {
        $batch = [$this->item(entryReference: 'r1'), $this->item(entryReference: 'r2')];

        $this->assertSame(2, $this->ingestor->ingest($this->account, $batch, now()->toImmutable()));
        $this->assertSame(0, $this->ingestor->ingest($this->account, $batch, now()->toImmutable()));
        $this->assertSame(2, $this->account->transactions()->count());
        $this->assertSame(2, $this->account->transactions()->withCount('parts')->get()->sum('parts_count'));
    }

    public function test_identical_unreferenced_items_survive_resync(): void
    {
        $coffee = $this->item(entryReference: null, amount: '890.00', date: '2027-01-08', counterparty: 'Kavezo');
        $this->assertSame(2, $this->ingestor->ingest($this->account, [$coffee, $coffee], now()->toImmutable()));
        $this->assertSame(0, $this->ingestor->ingest($this->account, [$coffee, $coffee], now()->toImmutable()));
        $this->assertSame(2, $this->account->transactions()->count());
        $this->assertSame(
            [':0', ':1'],
            $this->account->transactions()->orderBy('id')->pluck('dedup_key')->map(fn (string $k): string => substr($k, -2))->all(),
        );
    }

    public function test_iban_is_normalised_before_storing_and_hashing(): void
    {
        $a = $this->item(entryReference: null, iban: 'hu42 1177 3016');
        $b = $this->item(entryReference: null, iban: 'HU4211773016');

        $this->assertSame(1, $this->ingestor->ingest($this->account, [$a], now()->toImmutable()));
        $this->assertSame(0, $this->ingestor->ingest($this->account, [$b], now()->toImmutable()));
        $this->assertSame('HU4211773016', $this->account->transactions()->sole()->counterparty_iban);
    }

    public function test_admin_account_items_are_delayed_for_member(): void
    {
        $importedAt = CarbonImmutable::parse('2027-01-10 08:00:00', 'UTC');
        $adminAccount = Account::factory()->create(['user_id' => User::factory()->admin()->create()]);
        $memberAccount = Account::factory()->create(['user_id' => User::factory()->create()]);

        $this->ingestor->ingest($adminAccount, [$this->item()], $importedAt);
        $this->ingestor->ingest($memberAccount, [$this->item()], $importedAt);

        $admin = $adminAccount->transactions()->sole();
        $this->assertEquals($importedAt->addHours(24), $admin->visible_to_member_at);
        $this->assertEquals($importedAt, $admin->imported_at);
        $this->assertEquals($importedAt, $memberAccount->transactions()->sole()->visible_to_member_at);
    }

    public function test_conversion_failure_inserts_nothing(): void
    {
        $batch = [$this->item(entryReference: 'a', currency: 'EUR'), $this->item(entryReference: 'b', currency: 'XXX')];

        try {
            $this->ingestor->ingest($this->account, $batch, now()->toImmutable());
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $this->account->transactions()->count());
    }
}
