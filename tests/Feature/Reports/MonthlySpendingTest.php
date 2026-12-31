<?php

namespace Tests\Feature\Reports;

use App\Enums\CategoryType;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Reports\MonthlySpending;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlySpendingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 06:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
        $this->account = Account::factory()->for($this->admin)->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function part(Account $account, string $bookedOn, int $amount, ?Category $category, array $attributes = [], array $txAttributes = []): TransactionPart
    {
        $importedAt = CarbonImmutable::parse('2026-12-01 06:00:00');
        $tx = Transaction::factory()->forAccount($account)->create($txAttributes + [
            'booked_on' => $bookedOn,
            'amount_minor' => $amount,
            'amount_huf_minor' => $amount,
            'imported_at' => $importedAt,
            'visible_to_member_at' => Transaction::memberVisibleAt($account, $importedAt),
        ]);

        return TransactionPart::factory()->for($tx)->create($attributes + [
            'amount_huf_minor' => $amount,
            'category_id' => $category?->id,
        ]);
    }

    private function category(string $name, CategoryType $type = CategoryType::Expense, ?Category $parent = null): Category
    {
        return Category::factory()->create(['name' => $name, 'type' => $type, 'parent_id' => $parent?->id]);
    }

    private function range(string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return [CarbonImmutable::parse($from), CarbonImmutable::parse($to)];
    }

    public function test_expense_rolls_subcategories_into_their_main_category_and_keeps_uncategorized_apart(): void
    {
        $food = $this->category('Élelmiszer');
        $groceries = $this->category('Bevásárlás', parent: $food);
        $salary = $this->category('Fizetés', CategoryType::Income);
        $move = $this->category('Átvezetés', CategoryType::Transfer);

        $this->part($this->account, '2026-11-05', -1000000, $food);
        $this->part($this->account, '2026-11-06', -500000, $groceries);
        $this->part($this->account, '2026-11-07', -200000, null);
        $this->part($this->account, '2026-11-08', 300000, null);
        $this->part($this->account, '2026-11-09', 5000000, $salary);
        $this->part($this->account, '2026-11-10', -2000000, $move);

        $report = new MonthlySpending;
        [$from, $to] = $this->range();

        $this->assertEquals(['2026-11' => [$food->id => 1500000, 0 => 200000]], $report->byMainCategory($this->admin, $from, $to));
        $this->assertSame(['expense' => 1700000, 'income' => 5300000], $report->totals($this->admin, $from));
    }

    public function test_refund_in_an_expense_category_lowers_expense_and_is_not_income(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-11-05', -1000000, $food);
        $this->part($this->account, '2026-11-06', 400000, $food);

        $report = new MonthlySpending;
        [$from, $to] = $this->range();

        $this->assertSame(['2026-11' => [$food->id => 600000]], $report->byMainCategory($this->admin, $from, $to));
        $this->assertSame(['expense' => 600000, 'income' => 0], $report->totals($this->admin, $from));
    }

    public function test_member_sees_no_hidden_part_hidden_account_or_delayed_row(): void
    {
        $food = $this->category('Élelmiszer');
        $hiddenAccount = Account::factory()->for($this->admin)->hidden()->create();

        $this->part($this->account, '2026-11-05', -100000, $food);
        $this->part($this->account, '2026-11-05', -200000, $food, ['is_hidden' => true]);
        $this->part($hiddenAccount, '2026-11-05', -400000, $food);
        $this->part($this->account, '2026-11-05', -800000, $food, [], ['visible_to_member_at' => '2027-02-01 00:00:00']);

        $report = new MonthlySpending;
        [$from, $to] = $this->range();

        $this->assertSame(['2026-11' => [$food->id => 100000]], $report->byMainCategory($this->member, $from, $to));
        $this->assertSame(['2026-11' => [$food->id => 1500000]], $report->byMainCategory($this->admin, $from, $to));
    }

    public function test_mine_scope_counts_only_parts_for_that_beneficiary(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-11-05', -100000, $food, ['beneficiary_user_id' => $this->admin->id]);
        $this->part($this->account, '2026-11-05', -200000, $food, ['beneficiary_user_id' => $this->member->id]);
        $this->part($this->account, '2026-11-05', -400000, $food, ['beneficiary_user_id' => null]);

        [$from, $to] = $this->range();

        $this->assertSame(
            ['2026-11' => [$food->id => 100000]],
            (new MonthlySpending)->byMainCategory($this->admin, $from, $to, $this->admin->id),
        );
    }

    public function test_months_are_budapest_calendar_months_by_booked_on(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-10-31', -100000, $food);
        $this->part($this->account, '2026-11-01', -200000, $food);

        $result = (new MonthlySpending)->byMainCategory(
            $this->admin,
            CarbonImmutable::parse('2026-10-15'),
            CarbonImmutable::parse('2026-11-15'),
        );

        $this->assertSame(['2026-10' => [$food->id => 100000], '2026-11' => [$food->id => 200000]], $result);
    }
}
