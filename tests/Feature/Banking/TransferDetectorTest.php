<?php

namespace Tests\Feature\Banking;

use App\Banking\TransferDetector;
use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferDetectorTest extends TestCase
{
    use RefreshDatabase;

    private Category $transfer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->transfer = Category::factory()->create([
            'name' => 'Átvezetés',
            'type' => CategoryType::Transfer,
            'system_key' => 'transfer',
        ]);
    }

    private function account(?User $user = null, string $currency = 'HUF', ?string $iban = null, bool $tracked = true, bool $hidden = false): Account
    {
        return Account::factory()->create(array_filter([
            'user_id' => ($user ?? User::factory()->create(['is_admin' => true]))->id,
            'currency' => $currency,
            'iban' => $iban,
            'is_tracked' => $tracked,
            'is_hidden' => $hidden,
        ], fn ($v) => $v !== null));
    }

    private function tx(Account $account, int $amount, string $date, ?string $counterpartyIban = null, ?string $currency = null): Transaction
    {
        $transaction = Transaction::factory()->forAccount($account)->create([
            'amount_minor' => $amount,
            'amount_huf_minor' => $amount,
            'booked_on' => $date,
            'counterparty_iban' => $counterpartyIban,
        ] + ($currency === null ? [] : ['currency' => $currency]));

        TransactionPart::factory()->create([
            'transaction_id' => $transaction->id,
            'amount_huf_minor' => $amount,
        ]);

        return $transaction;
    }

    private function part(Transaction $transaction): TransactionPart
    {
        return $transaction->parts()->firstOrFail();
    }

    private function assertTransfer(Transaction $transaction): void
    {
        $part = $this->part($transaction);
        $this->assertSame($this->transfer->id, $part->category_id);
        $this->assertSame(CategorizedBy::Transfer, $part->categorized_by);
        $this->assertNull($part->beneficiary_user_id);
    }

    private function assertUntouched(Transaction $transaction): void
    {
        $part = $this->part($transaction);
        $this->assertNull($part->category_id);
        $this->assertNull($part->categorized_by);
        $this->assertNull($transaction->refresh()->transfer_peer_id);
    }

    private function detect(): int
    {
        return app(TransferDetector::class)->run();
    }

    public function test_iban_of_own_account_marks_transfer(): void
    {
        $cib = $this->account();
        $this->account(iban: 'HU42 1177 3016 1111 1018 0000 0000');
        $debit = $this->tx($cib, -5000000, '2027-01-08', 'hu42117730161111101800000000');

        $this->assertSame(1, $this->detect());

        $this->assertTransfer($debit);
        $this->assertNull($debit->refresh()->transfer_peer_id);
    }

    public function test_matching_amounts_within_three_days_pair_up(): void
    {
        $cib = $this->account();
        $revolut = $this->account();
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($revolut, 2000000, '2027-01-09');

        $this->assertSame(2, $this->detect());

        $this->assertTransfer($debit);
        $this->assertTransfer($credit);
        $this->assertSame($credit->id, $debit->refresh()->transfer_peer_id);
        $this->assertSame($debit->id, $credit->refresh()->transfer_peer_id);
    }

    public function test_four_days_apart_or_different_currency_does_not_pair(): void
    {
        $cib = $this->account();
        $revolut = $this->account();
        $eur = $this->account(currency: 'EUR');
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $late = $this->tx($revolut, 2000000, '2027-01-12');
        $other = $this->tx($eur, 2000000, '2027-01-08');

        $this->assertSame(0, $this->detect());

        $this->assertUntouched($debit);
        $this->assertUntouched($late);
        $this->assertUntouched($other);
    }

    public function test_each_leg_pairs_once(): void
    {
        $cib = $this->account();
        $revolut = $this->account();
        $this->tx($cib, -2000000, '2027-01-08');
        $this->tx($cib, -2000000, '2027-01-08');
        $this->tx($revolut, 2000000, '2027-01-08');

        $this->assertSame(2, $this->detect());
        $this->assertSame(2, TransactionPart::query()->where('categorized_by', CategorizedBy::Transfer)->count());
    }

    public function test_closest_date_wins_the_pairing(): void
    {
        $cib = $this->account();
        $revolut = $this->account();
        $far = $this->tx($cib, -2000000, '2027-01-05');
        $near = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($revolut, 2000000, '2027-01-09');

        $this->detect();

        $this->assertSame($near->id, $credit->refresh()->transfer_peer_id);
        $this->assertUntouched($far);
    }

    public function test_manually_categorized_parts_are_left_alone(): void
    {
        $cib = $this->account();
        $revolut = $this->account();
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($revolut, 2000000, '2027-01-08');
        $this->part($debit)->update(['categorized_by' => CategorizedBy::Manual]);

        $this->assertSame(0, $this->detect());

        $this->assertSame(CategorizedBy::Manual, $this->part($debit)->categorized_by);
        $this->assertNull($this->part($debit)->category_id);
        $this->assertUntouched($credit);
    }

    public function test_transfer_detection_overrides_automatic_category(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $cib = $this->account($admin);
        $revolut = $this->account($admin, iban: 'HU22222222222222222222222222');
        $food = Category::factory()->create();
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $this->part($debit)->update([
            'category_id' => $food->id,
            'categorized_by' => CategorizedBy::Rule,
            'beneficiary_user_id' => $admin->id,
            'is_hidden' => true,
        ]);

        $this->assertSame(0, $this->detect());
        $this->assertSame(CategorizedBy::Rule, $this->part($debit)->categorized_by);

        $credit = $this->tx($revolut, 2000000, '2027-01-09');
        $learned = $this->tx($cib, -1000, '2027-01-09', 'HU22222222222222222222222222');
        $this->part($learned)->update(['category_id' => $food->id, 'categorized_by' => CategorizedBy::Learned]);

        $this->assertSame(3, $this->detect());

        $this->assertTransfer($debit);
        $this->assertTransfer($credit);
        $this->assertTransfer($learned);
        $this->assertSame($credit->id, $debit->refresh()->transfer_peer_id);
        $this->assertSame($debit->id, $credit->refresh()->transfer_peer_id);
        $this->assertTrue($this->part($debit)->is_hidden);
        $this->assertFalse($this->part($learned)->is_hidden);
    }

    public function test_leg_paired_with_hidden_account_is_hidden_too(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $cib = $this->account($admin);
        $hiddenRevolut = $this->account($admin, hidden: true);
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($hiddenRevolut, 2000000, '2027-01-08');

        $this->detect();

        $this->assertTrue($this->part($debit)->is_hidden);
        $this->assertFalse($this->part($credit)->is_hidden);
    }

    public function test_member_owned_leg_is_never_hidden(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['is_admin' => false]);
        $hiddenAdmin = $this->account($admin, hidden: true);
        $memberAccount = $this->account($member);
        $debit = $this->tx($memberAccount, -2000000, '2027-01-08');
        $credit = $this->tx($hiddenAdmin, 2000000, '2027-01-08');

        $this->detect();

        $this->assertFalse($this->part($debit)->is_hidden);
        $this->assertFalse($this->part($credit)->is_hidden);
    }

    public function test_rule_a_hides_admin_leg_naming_a_hidden_account(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $cib = $this->account($admin);
        $this->account($admin, iban: 'HU11111111111111111111111111', hidden: true);
        $debit = $this->tx($cib, -1000, '2027-01-08', 'HU11111111111111111111111111');

        $this->detect();

        $this->assertTrue($this->part($debit)->is_hidden);
    }

    private function hideAccount(User $admin, Account $account, bool $hidden = true): void
    {
        $this->actingAs($admin)
            ->patch(route('accounts.update', $account), ['name' => $account->name, 'is_tracked' => true, 'is_hidden' => $hidden])
            ->assertRedirect();
    }

    public function test_hiding_an_account_later_hides_the_paired_leg_on_the_other_admin_account(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $cib = $this->account($admin);
        $revolut = $this->account($admin);
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($revolut, 2000000, '2027-01-08');
        $this->detect();
        $this->assertFalse($this->part($debit)->is_hidden);

        $this->hideAccount($admin, $revolut);

        $this->assertTrue($this->part($debit)->is_hidden);
        $this->assertFalse($this->part($credit)->is_hidden);
        $this->assertTrue($revolut->refresh()->is_hidden);
    }

    public function test_hiding_an_account_later_hides_an_open_rule_a_leg_naming_its_iban(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $cib = $this->account($admin);
        $revolut = $this->account($admin, iban: 'HU11111111111111111111111111');
        $open = $this->tx($cib, -1000, '2027-01-08', 'hu11 1111 1111 1111 1111 1111 1111');
        $unrelated = $this->tx($cib, -500, '2027-01-08', 'HU99999999999999999999999999');
        $this->detect();
        $this->assertFalse($this->part($open)->is_hidden);

        $this->hideAccount($admin, $revolut);

        $this->assertTrue($this->part($open)->is_hidden);
        $this->assertFalse($this->part($unrelated)->is_hidden);
    }

    public function test_hiding_an_account_later_never_hides_a_member_leg(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['is_admin' => false]);
        $adminAccount = $this->account($admin, iban: 'HU11111111111111111111111111');
        $memberAccount = $this->account($member);
        $paired = $this->tx($memberAccount, -2000000, '2027-01-08');
        $this->tx($adminAccount, 2000000, '2027-01-08');
        $open = $this->tx($memberAccount, -1000, '2027-01-09', 'HU11111111111111111111111111');
        $this->detect();

        $this->hideAccount($admin, $adminAccount);

        $this->assertFalse($this->part($paired)->is_hidden);
        $this->assertFalse($this->part($open)->is_hidden);
        $this->assertSame(CategorizedBy::Transfer, $this->part($paired)->categorized_by);
    }

    public function test_unhiding_an_account_leaves_the_legs_hidden(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $cib = $this->account($admin);
        $revolut = $this->account($admin);
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $this->tx($revolut, 2000000, '2027-01-08');
        $this->detect();
        $this->hideAccount($admin, $revolut);

        $this->hideAccount($admin, $revolut, false);

        $this->assertFalse($revolut->refresh()->is_hidden);
        $this->assertTrue($this->part($debit)->is_hidden);
    }

    public function test_open_leg_pairs_with_a_later_mirror(): void
    {
        $cib = $this->account();
        $revolut = $this->account(iban: 'HU22222222222222222222222222');
        $debit = $this->tx($cib, -2000000, '2027-01-08', 'HU22222222222222222222222222');

        $this->assertSame(1, $this->detect());
        $this->assertTransfer($debit);
        $this->assertNull($debit->refresh()->transfer_peer_id);

        $credit = $this->tx($revolut, 2000000, '2027-01-09');

        $this->assertSame(1, $this->detect());
        $this->assertTransfer($credit);
        $this->assertSame($credit->id, $debit->refresh()->transfer_peer_id);
        $this->assertSame($debit->id, $credit->refresh()->transfer_peer_id);
    }

    public function test_leg_naming_a_foreign_iban_does_not_pair(): void
    {
        $cib = $this->account();
        $revolut = $this->account();
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($revolut, 2000000, '2027-01-08', 'HU99999999999999999999999999');

        $this->assertSame(0, $this->detect());

        $this->assertUntouched($debit);
        $this->assertUntouched($credit);
    }

    public function test_untracked_counterparty_is_not_a_transfer(): void
    {
        $cib = $this->account();
        $this->account(iban: 'HU33333333333333333333333333', tracked: false);
        $debit = $this->tx($cib, -1000, '2027-01-08', 'HU33333333333333333333333333');

        $this->assertSame(0, $this->detect());

        $this->assertUntouched($debit);
    }

    public function test_untracked_accounts_do_not_pair(): void
    {
        $cib = $this->account();
        $untracked = $this->account(tracked: false);
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($untracked, 2000000, '2027-01-08');

        $this->assertSame(0, $this->detect());

        $this->assertUntouched($debit);
        $this->assertUntouched($credit);
    }

    public function test_own_iban_is_not_a_transfer(): void
    {
        $cib = $this->account(iban: 'HU44444444444444444444444444');
        $debit = $this->tx($cib, -1000, '2027-01-08', 'HU44444444444444444444444444');

        $this->assertSame(0, $this->detect());

        $this->assertUntouched($debit);
    }

    public function test_second_run_changes_nothing(): void
    {
        $cib = $this->account();
        $revolut = $this->account(iban: 'HU22222222222222222222222222');
        $this->tx($cib, -2000000, '2027-01-08');
        $this->tx($revolut, 2000000, '2027-01-09');
        $this->tx($cib, -1000, '2027-01-09', 'HU22222222222222222222222222');

        $this->assertSame(3, $this->detect());
        $before = TransactionPart::query()->orderBy('id')->get()->toArray();
        $peers = Transaction::query()->orderBy('id')->pluck('transfer_peer_id')->all();

        $this->assertSame(0, $this->detect());

        $this->assertSame($before, TransactionPart::query()->orderBy('id')->get()->toArray());
        $this->assertSame($peers, Transaction::query()->orderBy('id')->pluck('transfer_peer_id')->all());
    }

    public function test_sync_command_runs_the_detector(): void
    {
        $cib = $this->account();
        $revolut = $this->account();
        $debit = $this->tx($cib, -2000000, '2027-01-08');
        $credit = $this->tx($revolut, 2000000, '2027-01-08');

        $this->artisan('budget:sync')
            ->expectsOutputToContain('0 kapcsolat, 0 új tétel, 0 hiba')
            ->expectsOutputToContain('2 átvezetés')
            ->assertSuccessful();

        $this->assertTransfer($debit);
        $this->assertTransfer($credit);
    }
}
