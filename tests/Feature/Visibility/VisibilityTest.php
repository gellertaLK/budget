<?php

namespace Tests\Feature\Visibility;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
    }

    /**
     * @param  list<array{int, bool}>|null  $parts  [amount_huf_minor, is_hidden] pairs
     */
    private function bankTx(
        User $owner,
        ?CarbonInterface $importedAt = null,
        int $amountHufMinor = -1000000,
        ?array $parts = null,
        bool $accountHidden = false,
    ): Transaction {
        $account = Account::factory()->for($owner)->create(['is_hidden' => $accountHidden]);
        $importedAt = CarbonImmutable::instance($importedAt ?? now());

        $tx = Transaction::factory()->forAccount($account)->create([
            'amount_minor' => $amountHufMinor,
            'amount_huf_minor' => $amountHufMinor,
            'imported_at' => $importedAt,
            'visible_to_member_at' => Transaction::memberVisibleAt($account, $importedAt),
        ]);

        foreach ($parts ?? [[$amountHufMinor, false]] as [$amount, $hidden]) {
            TransactionPart::factory()->for($tx)->create([
                'amount_huf_minor' => $amount,
                'is_hidden' => $hidden,
            ]);
        }

        return $tx;
    }

    public function test_member_sees_admin_item_only_after_24_hours(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $tx = $this->bankTx(owner: $this->admin, importedAt: now());

        $this->travelTo('2027-01-11 05:59:59');
        $this->assertFalse(Transaction::visibleTo($this->member)->whereKey($tx)->exists());

        $this->travelTo('2027-01-11 06:00:00');
        $this->assertTrue(Transaction::visibleTo($this->member)->whereKey($tx)->exists());
    }

    public function test_member_items_are_visible_to_everyone_immediately(): void
    {
        $tx = $this->bankTx(owner: $this->member, importedAt: now());

        $this->assertTrue(Transaction::visibleTo($this->member)->whereKey($tx)->exists());
        $this->assertTrue(Transaction::visibleTo($this->admin)->whereKey($tx)->exists());
    }

    public function test_admin_sees_everything(): void
    {
        $hiddenPart = $this->bankTx(owner: $this->admin, parts: [[-1000000, true]]);
        $hiddenAccount = $this->bankTx(owner: $this->admin, accountHidden: true);
        $inDelay = $this->bankTx(owner: $this->admin, importedAt: now());

        foreach ([$hiddenPart, $hiddenAccount, $inDelay] as $tx) {
            $this->assertTrue(Transaction::visibleTo($this->admin)->whereKey($tx)->exists());
        }
        $this->assertSame(3, TransactionPart::visibleTo($this->admin)->count());
        $this->assertSame(3, Account::visibleTo($this->admin)->count());
    }

    public function test_hidden_account_hides_its_transactions_from_member(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $tx = $this->bankTx(owner: $this->admin, accountHidden: true);
        $this->travelTo('2027-01-12 06:00:00');

        $this->assertFalse(Transaction::visibleTo($this->member)->whereKey($tx)->exists());
        $this->assertFalse(TransactionPart::visibleTo($this->member)->where('transaction_id', $tx->id)->exists());
        $this->assertSame(0, Account::visibleTo($this->member)->count());
    }

    public function test_fully_hidden_transaction_is_invisible_to_member(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $tx = $this->bankTx(owner: $this->admin, parts: [[-600000, true], [-400000, true]]);
        $this->travelTo('2027-01-12 06:00:00');

        $this->assertFalse(Transaction::visibleTo($this->member)->whereKey($tx)->exists());
        $this->assertFalse(TransactionPart::visibleTo($this->member)->where('transaction_id', $tx->id)->exists());
    }

    public function test_partly_hidden_transaction_shows_only_visible_sum(): void
    {
        $tx = $this->bankTx(owner: $this->member, amountHufMinor: -2500000, parts: [[-1500000, false], [-1000000, true]]);

        $row = Transaction::visibleTo($this->member)->withVisibleAmount($this->member)->whereKey($tx)->first();
        $this->assertSame(-1500000, $row->visible_amount_huf_minor);
        $this->assertSame(-2500000, Transaction::withVisibleAmount($this->admin)->find($tx->id)->visible_amount_huf_minor);
        $this->assertSame(1, TransactionPart::visibleTo($this->member)->where('transaction_id', $tx->id)->count());
    }

    public function test_visible_amount_alone_is_zero_for_items_the_member_cannot_see(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $inDelay = $this->bankTx(owner: $this->admin);
        $hiddenAccount = $this->bankTx(owner: $this->admin, accountHidden: true);
        $this->travelTo('2027-01-10 07:00:00');

        $this->assertSame(0, Transaction::withVisibleAmount($this->member)->find($inDelay->id)->visible_amount_huf_minor);
        $this->assertSame(0, Transaction::withVisibleAmount($this->member)->find($hiddenAccount->id)->visible_amount_huf_minor);
        $this->assertSame(-1000000, Transaction::withVisibleAmount($this->admin)->find($inDelay->id)->visible_amount_huf_minor);
    }

    public function test_hiding_inside_the_delay_window_means_member_never_sees_it(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $tx = $this->bankTx(owner: $this->admin);

        $this->travelTo('2027-01-10 07:00:00');
        $tx->parts()->update(['is_hidden' => true]);

        $this->travelTo('2027-01-11 07:00:00');
        $this->assertFalse(Transaction::visibleTo($this->member)->whereKey($tx)->exists());
    }

    public function test_member_visible_at_rule(): void
    {
        $t = CarbonImmutable::parse('2027-01-10 06:00:00');
        $adminAccount = Account::factory()->for($this->admin)->create();
        $memberAccount = Account::factory()->for($this->member)->create();

        $this->assertTrue(Transaction::memberVisibleAt($adminAccount, $t)->equalTo($t->addHours(24)));
        $this->assertTrue(Transaction::memberVisibleAt($memberAccount, $t)->equalTo($t));
    }
}
