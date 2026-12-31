<?php

namespace Tests\Feature\Reports;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Reports\Coverage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoverageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-08-10 06:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
    }

    private function row(Account $account, string $bookedOn, bool $hidden = false): void
    {
        $importedAt = CarbonImmutable::parse('2026-01-01 06:00:00');
        $tx = Transaction::factory()->forAccount($account)->create([
            'booked_on' => $bookedOn,
            'amount_minor' => -1000,
            'amount_huf_minor' => -1000,
            'imported_at' => $importedAt,
            'visible_to_member_at' => Transaction::memberVisibleAt($account, $importedAt),
        ]);
        TransactionPart::factory()->for($tx)->create(['amount_huf_minor' => -1000, 'is_hidden' => $hidden]);
    }

    private function month(string $month): CarbonImmutable
    {
        return CarbonImmutable::parse($month.'-01');
    }

    public function test_month_is_complete_only_when_every_tracked_account_started_by_its_first_day(): void
    {
        $a = Account::factory()->for($this->admin)->create();
        $b = Account::factory()->for($this->admin)->create();
        $this->row($a, '2025-12-29');
        $this->row($b, '2026-06-01');

        $coverage = new Coverage;

        $this->assertFalse($coverage->isComplete($this->admin, $this->month('2026-05')));
        $this->assertTrue($coverage->isComplete($this->admin, $this->month('2026-06')));
        $this->assertTrue($coverage->isComplete($this->admin, $this->month('2026-07')));
        $this->assertFalse($coverage->isComplete($this->admin, $this->month('2026-08')));
        $this->assertEquals(
            [$a->id => CarbonImmutable::parse('2025-12-29'), $b->id => CarbonImmutable::parse('2026-06-01')],
            $coverage->startOf($this->admin),
        );
    }

    public function test_untracked_accounts_do_not_count(): void
    {
        $a = Account::factory()->for($this->admin)->create();
        $b = Account::factory()->for($this->admin)->create(['is_tracked' => false]);
        $this->row($a, '2025-12-29');
        $this->row($b, '2026-06-01');

        $coverage = new Coverage;

        $this->assertTrue($coverage->isComplete($this->admin, $this->month('2026-05')));
        $this->assertTrue($coverage->isComplete($this->admin, $this->month('2026-01')));
        $this->assertFalse($coverage->isComplete($this->admin, $this->month('2025-11')));
    }

    public function test_no_covered_account_means_not_complete(): void
    {
        $this->assertFalse((new Coverage)->isComplete($this->admin, $this->month('2026-05')));
        $this->assertNull((new Coverage)->earliestMonth($this->admin));
    }

    public function test_member_ignores_hidden_admin_account(): void
    {
        $a = Account::factory()->for($this->admin)->create();
        $hidden = Account::factory()->for($this->admin)->hidden()->create();
        $this->row($a, '2025-12-29');
        $this->row($hidden, '2026-06-01');

        $coverage = new Coverage;

        $this->assertTrue($coverage->isComplete($this->member, $this->month('2026-05')));
        $this->assertFalse($coverage->isComplete($this->admin, $this->month('2026-05')));
    }

    public function test_hidden_parts_still_set_the_start_of_a_visible_account(): void
    {
        $a = Account::factory()->for($this->admin)->create();
        $this->row($a, '2026-03-15', hidden: true);
        $this->row($a, '2026-06-01');

        $this->assertEquals([$a->id => CarbonImmutable::parse('2026-03-15')], (new Coverage)->startOf($this->member));
    }

    public function test_earliest_month_is_the_first_day_of_the_earliest_visible_transaction_month(): void
    {
        $a = Account::factory()->for($this->admin)->create();
        $this->row($a, '2026-03-15', hidden: true);
        $this->row($a, '2026-05-20');

        $this->assertEquals(CarbonImmutable::parse('2026-03-01'), (new Coverage)->earliestMonth($this->admin));
        $this->assertEquals(CarbonImmutable::parse('2026-05-01'), (new Coverage)->earliestMonth($this->member));
    }
}
