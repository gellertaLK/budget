<?php

namespace Tests\Feature\Transactions;

use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

class TransactionListTest extends TestCase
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
     * @param  list<array{int, bool, ?Category}>  $parts  [amount_huf_minor, is_hidden, category] per part, in sort order
     * @param  array<string, mixed>  $attributes
     */
    private function tx(Account $account, string $bookedOn, array $parts, array $attributes = []): Transaction
    {
        $total = array_sum(array_column($parts, 0));
        $importedAt = CarbonImmutable::parse('2027-01-10 06:00:00');

        $tx = Transaction::factory()->forAccount($account)->create($attributes + [
            'booked_on' => $bookedOn,
            'amount_minor' => $total,
            'amount_huf_minor' => $total,
            'imported_at' => $importedAt,
            'visible_to_member_at' => Transaction::memberVisibleAt($account, $importedAt),
        ]);

        foreach ($parts as $sort => [$amount, $hidden, $category]) {
            TransactionPart::factory()->for($tx)->create([
                'amount_huf_minor' => $amount,
                'is_hidden' => $hidden,
                'category_id' => $category?->id,
                'sort' => $sort,
            ]);
        }

        return $tx;
    }

    private function props(User $user, array $query = []): array
    {
        return $this->actingAs($user)
            ->get(route('transactions.index', $query))
            ->assertOk()
            ->viewData('page')['props'];
    }

    public function test_member_props_never_contain_hidden_data(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $food = Category::factory()->create(['name' => 'Élelmiszer', 'type' => CategoryType::Expense]);
        $secret = Category::factory()->create(['name' => 'Titkos kategória', 'type' => CategoryType::Expense]);

        $cib = Account::factory()->for($this->admin)->create(['name' => 'CIB közös']);
        $secretAccount = Account::factory()->for($this->admin)->hidden()->create(['name' => 'Titkos számla']);
        $memberAccount = Account::factory()->for($this->member)->create(['name' => 'Anna OTP']);

        $this->tx($cib, '2027-01-05', [[-1000000, true, $secret], [-1500000, false, $food]], [
            'counterparty_name' => 'Spar',
        ]);
        $this->tx($secretAccount, '2027-01-06', [[-777777, false, $food]], ['counterparty_name' => 'Rejtett bolt']);
        // An admin item the member may not see yet: imported just now, so still inside the 24 hour delay.
        $this->tx($cib, '2027-01-07', [[-333333, false, $food]], [
            'counterparty_name' => 'Késleltetett bolt',
            'imported_at' => '2027-01-11 00:00:00',
            'visible_to_member_at' => '2027-01-12 00:00:00',
        ]);
        $this->tx($memberAccount, '2027-01-08', [[-200000, false, null]], ['counterparty_name' => 'Pékség']);

        // Only the first item is past its delay: it was imported at 06:00 on the 10th and the delay is 24 hours.
        $this->travelTo('2027-01-11 06:00:01');

        $props = $this->props($this->member, ['month' => '2027-01']);
        // The category list is public by design and holds every category name, so it is the one prop left out of the scan.
        $json = json_encode(Arr::except($props, ['categories']), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Titkos számla', json_encode($props['categories'], JSON_UNESCAPED_UNICODE));

        $rows = collect($props['transactions']['data']);
        $this->assertEqualsCanonicalizing(['Spar', 'Pékség'], $rows->pluck('counterparty_name')->all());
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('id', $row);
        }
        $first = $rows->firstWhere('counterparty_name', 'Spar');
        $this->assertSame(-1500000, $first['amount_huf_minor']);
        $this->assertSame(
            [['amount_huf_minor' => -1500000, 'category_id' => $food->id, 'category_name' => 'Élelmiszer', 'beneficiary_user_id' => null, 'auto' => false]],
            $first['parts'],
        );
        $this->assertSame(-1500000, $first['amount_minor']);
        $this->assertNull($rows->firstWhere('counterparty_name', 'Pékség')['parts'][0]['category_name']);

        $this->assertStringNotContainsString('is_hidden', $json);
        $this->assertStringNotContainsString('hideable', $json);
        $this->assertStringNotContainsString('Titkos', $json);
        $this->assertStringNotContainsString('Rejtett bolt', $json);
        $this->assertStringNotContainsString('Késleltetett', $json);
        $this->assertStringNotContainsString('1000000', $json);
        $this->assertStringNotContainsString('2500000', $json);
        $this->assertStringNotContainsString('777777', $json);
        $this->assertStringNotContainsString('333333', $json);
        $this->assertEqualsCanonicalizing(['CIB közös', 'Anna OTP'], collect($props['accounts'])->pluck('name')->all());
        $this->assertSame(1500000 + 200000, $props['totals']['spending_huf_minor']);
    }

    public function test_member_totals_ignore_hidden_and_delayed_parts(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $expense = Category::factory()->create(['type' => CategoryType::Expense]);
        $income = Category::factory()->create(['type' => CategoryType::Income]);
        $cib = Account::factory()->for($this->admin)->create();
        $own = Account::factory()->for($this->member)->create();

        $this->tx($cib, '2027-01-03', [[-1000, false, $expense], [-5000, true, $expense]]);
        $this->tx($cib, '2027-01-04', [[-9000, false, $expense]], [
            'visible_to_member_at' => '2027-01-12 00:00:00',
        ]);
        $this->tx($own, '2027-01-05', [[-400, false, null], [250, false, null], [90000, false, $income]]);
        $this->tx($own, '2027-01-06', [[-300, false, $expense]]);
        $this->tx($own, '2027-02-01', [[-800000, false, $expense]]);

        $this->travelTo('2027-01-11 06:00:01');
        $props = $this->props($this->member, ['month' => '2027-01']);

        // Visible: -1000 (cib), -400 uncategorized, -300; the +250 uncategorized credit is ignored.
        $this->assertSame(1700, $props['totals']['spending_huf_minor']);

        $byAccount = $this->props($this->member, ['month' => '2027-01', 'account' => $cib->public_id]);
        $this->assertSame(1000, $byAccount['totals']['spending_huf_minor']);

        $admin = $this->props($this->admin, ['month' => '2027-01']);
        $this->assertSame(1000 + 5000 + 9000 + 400 + 300, $admin['totals']['spending_huf_minor']);
    }

    public function test_rows_carry_parts_with_the_auto_flag_and_the_page_carries_categories_and_users(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $food = Category::factory()->create(['name' => 'Élelmiszer', 'type' => CategoryType::Expense]);
        $inactive = User::factory()->create(['is_active' => false]);
        $account = Account::factory()->for($this->admin)->create();

        $tx = $this->tx($account, '2027-01-05', [[-1000, false, $food], [-500, true, null]], ['note' => 'Hétvégi bevásárlás']);
        $tx->parts()->orderBy('sort')->first()->update([
            'categorized_by' => CategorizedBy::Rule,
            'beneficiary_user_id' => $this->member->id,
        ]);
        $tx->parts()->orderBy('sort')->skip(1)->first()->update(['categorized_by' => CategorizedBy::Manual]);

        $props = $this->props($this->admin, ['month' => '2027-01']);

        $row = $props['transactions']['data'][0];
        $this->assertSame('Hétvégi bevásárlás', $row['note']);
        $this->assertSame($this->admin->id, $row['account_owner_id']);
        $this->assertSame([
            ['amount_huf_minor' => -1000, 'category_id' => $food->id, 'category_name' => 'Élelmiszer', 'beneficiary_user_id' => $this->member->id, 'auto' => true, 'is_hidden' => false],
            ['amount_huf_minor' => -500, 'category_id' => null, 'category_name' => null, 'beneficiary_user_id' => null, 'auto' => false, 'is_hidden' => true],
        ], $row['parts']);

        $this->assertSame($food->id, $props['categories'][0]['id']);
        $this->assertArrayHasKey('children', $props['categories'][0]);
        $this->assertEqualsCanonicalizing(
            [
                ['id' => $this->admin->id, 'name' => $this->admin->name, 'is_active' => true],
                ['id' => $this->member->id, 'name' => $this->member->name, 'is_active' => true],
                ['id' => $inactive->id, 'name' => $inactive->name, 'is_active' => false],
            ],
            $props['users'],
        );
    }

    public function test_member_rows_carry_only_visible_parts_without_ids_sort_or_flags(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $food = Category::factory()->create(['type' => CategoryType::Expense]);
        $account = Account::factory()->for($this->admin)->create();
        $this->tx($account, '2027-01-05', [[-1000, true, $food], [-700, false, $food], [-300, false, null]]);
        $this->travelTo('2027-01-11 06:00:01');

        $row = $this->props($this->member, ['month' => '2027-01'])['transactions']['data'][0];

        $this->assertSame(-1000, $row['amount_huf_minor']);
        $this->assertCount(2, $row['parts']);
        foreach ($row['parts'] as $part) {
            $this->assertEqualsCanonicalizing(
                ['amount_huf_minor', 'category_id', 'category_name', 'beneficiary_user_id', 'auto'],
                array_keys($part),
            );
        }
        $this->assertSame([-700, -300], array_column($row['parts'], 'amount_huf_minor'));
        $this->assertArrayNotHasKey('is_hidden', $row);
        $this->assertStringNotContainsString('is_hidden', json_encode($row));
        $this->assertStringNotContainsString('1000', json_encode($row['parts']));
    }

    public function test_admin_sees_hidden_rows_flagged(): void
    {
        $mine = Account::factory()->for($this->admin)->create();
        $theirs = Account::factory()->for($this->member)->create();
        $hidden = $this->tx($mine, '2027-01-03', [[-100, true, null], [-200, true, null]]);
        $partly = $this->tx($mine, '2027-01-04', [[-100, true, null], [-200, false, null]]);
        $memberTx = $this->tx($theirs, '2027-01-05', [[-300, false, null]]);

        $rows = collect($this->props($this->admin, ['month' => '2027-01'])['transactions']['data'])->keyBy('public_id');

        $this->assertTrue($rows[$hidden->public_id]['is_hidden']);
        $this->assertTrue($rows[$hidden->public_id]['hideable']);
        $this->assertFalse($rows[$partly->public_id]['is_hidden']);
        $this->assertFalse($rows[$memberTx->public_id]['is_hidden']);
        $this->assertFalse($rows[$memberTx->public_id]['hideable']);
        $this->assertSame(-300, $rows[$partly->public_id]['amount_huf_minor']);
    }

    public function test_admin_can_hide_and_unhide_own_transaction(): void
    {
        $account = Account::factory()->for($this->admin)->create();
        $tx = $this->tx($account, '2027-01-03', [[-100, false, null], [-200, false, null]]);

        $this->actingAs($this->admin)
            ->from(route('transactions.index'))
            ->patch(route('transactions.hide', $tx), ['hidden' => true])
            ->assertRedirect(route('transactions.index'));
        $this->assertSame(0, $tx->parts()->where('is_hidden', false)->count());

        $this->actingAs($this->admin)
            ->patch(route('transactions.hide', $tx), ['hidden' => false])
            ->assertRedirect();
        $this->assertSame(0, $tx->parts()->where('is_hidden', true)->count());
    }

    public function test_admin_cannot_hide_member_transaction_and_member_cannot_hide(): void
    {
        $own = Account::factory()->for($this->admin)->create();
        $theirs = Account::factory()->for($this->member)->create();
        $memberTx = $this->tx($theirs, '2027-01-03', [[-100, false, null]], ['visible_to_member_at' => now()->subDay()]);
        $adminTx = $this->tx($own, '2027-01-03', [[-100, false, null]], ['visible_to_member_at' => now()->subDay()]);

        $this->actingAs($this->admin)->patch(route('transactions.hide', $memberTx), ['hidden' => true])->assertForbidden();
        $this->actingAs($this->member)->patch(route('transactions.hide', $adminTx), ['hidden' => true])->assertForbidden();
        $this->actingAs($this->member)->patch(route('transactions.hide', $memberTx), ['hidden' => true])->assertForbidden();

        $this->assertSame(0, TransactionPart::query()->where('is_hidden', true)->count());
    }

    public function test_hide_answers_404_for_rows_the_member_cannot_see(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $mine = Account::factory()->for($this->admin)->create();
        $secretAccount = Account::factory()->for($this->admin)->hidden()->create();
        $hidden = $this->tx($mine, '2027-01-03', [[-100, true, null]], ['visible_to_member_at' => now()->subDay()]);
        $delayed = $this->tx($mine, '2027-01-04', [[-100, false, null]], ['visible_to_member_at' => now()->addDay()]);
        $onSecret = $this->tx($secretAccount, '2027-01-05', [[-100, false, null]], ['visible_to_member_at' => now()->subDay()]);

        $missing = $this->actingAs($this->member)->patch(route('transactions.hide', Str::uuid()->toString()), ['hidden' => true]);
        $missing->assertNotFound();

        foreach ([$hidden, $delayed, $onSecret] as $tx) {
            $response = $this->actingAs($this->member)->patch(route('transactions.hide', $tx), ['hidden' => true]);
            $response->assertNotFound();
            $this->assertSame($missing->getContent(), $response->getContent());
        }

        // The admin can still reach (and unhide) his own hidden row.
        $this->actingAs($this->admin)->patch(route('transactions.hide', $hidden), ['hidden' => false])->assertRedirect();
        $this->assertSame(0, $hidden->parts()->where('is_hidden', true)->count());
    }

    public function test_out_of_range_month_falls_back_to_the_current_month(): void
    {
        $this->travelTo('2027-02-15 12:00:00');

        foreach (['0000-01', '1999-12', '2101-01', '9999-12'] as $month) {
            $this->assertSame('2027-02', $this->props($this->admin, ['month' => $month])['month']);
        }
    }

    public function test_non_huf_amount_is_scaled_for_member_when_parts_hidden(): void
    {
        $account = Account::factory()->for($this->admin)->create(['currency' => 'EUR']);
        $tx = $this->tx($account, '2027-01-03', [[-200000, false, null], [-200000, true, null]], [
            'currency' => 'EUR',
            'amount_minor' => -1000,
            'amount_huf_minor' => -400000,
            'visible_to_member_at' => now()->subDay(),
        ]);

        $member = collect($this->props($this->member, ['month' => '2027-01'])['transactions']['data'])->first();
        $this->assertSame(-500, $member['amount_minor']);
        $this->assertSame(-200000, $member['amount_huf_minor']);
        $this->assertSame('EUR', $member['currency']);

        $admin = collect($this->props($this->admin, ['month' => '2027-01'])['transactions']['data'])->firstWhere('public_id', $tx->public_id);
        $this->assertSame(-1000, $admin['amount_minor']);
    }

    public function test_non_huf_scaling_rounds_half_away_from_zero(): void
    {
        $account = Account::factory()->for($this->admin)->create(['currency' => 'EUR']);
        $tx = $this->tx($account, '2027-01-03', [[-100000, false, null], [-200000, true, null]], [
            'currency' => 'EUR',
            'amount_minor' => -1001,
            'amount_huf_minor' => -300000,
            'visible_to_member_at' => now()->subDay(),
        ]);

        // -1001 / 3 = -333.67 -> -334
        $row = collect($this->props($this->member, ['month' => '2027-01'])['transactions']['data'])->first();
        $this->assertSame(-334, $row['amount_minor']);
    }

    public function test_month_and_account_filters(): void
    {
        $a = Account::factory()->for($this->admin)->create(['name' => 'A számla']);
        $b = Account::factory()->for($this->admin)->create(['name' => 'B számla']);
        $inJanA = $this->tx($a, '2027-01-31', [[-100, false, null]]);
        $inJanB = $this->tx($b, '2027-01-01', [[-100, false, null]]);
        $inFeb = $this->tx($a, '2027-02-01', [[-100, false, null]]);

        $ids = fn (array $query) => collect($this->props($this->admin, $query)['transactions']['data'])->pluck('public_id')->all();

        $this->assertEqualsCanonicalizing([$inJanA->public_id, $inJanB->public_id], $ids(['month' => '2027-01']));
        $this->assertSame([$inFeb->public_id], $ids(['month' => '2027-02']));
        $this->assertSame([$inJanB->public_id], $ids(['month' => '2027-01', 'account' => $b->public_id]));

        $this->travelTo('2027-02-15 12:00:00');
        $props = $this->props($this->admin, ['month' => 'nonsense']);
        $this->assertSame('2027-02', $props['month']);
        $this->assertCount(13, $props['months']);
        $this->assertSame('2027-02', $props['months'][0]);
        $this->assertSame([$inFeb->public_id], collect($props['transactions']['data'])->pluck('public_id')->all());
    }

    /** @return list<string> */
    private function ids(User $user, array $query): array
    {
        return collect($this->props($user, $query)['transactions']['data'])->pluck('public_id')->all();
    }

    public function test_income_total_counts_income_categories_and_uncategorized_credits_only(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $food = Category::factory()->create(['type' => CategoryType::Expense]);
        $salary = Category::factory()->create(['type' => CategoryType::Income]);
        $move = Category::factory()->create(['type' => CategoryType::Transfer]);
        $cib = Account::factory()->for($this->admin)->create();
        $own = Account::factory()->for($this->member)->create();

        $this->tx($cib, '2027-01-02', [[5000000, false, $salary]]);
        $this->tx($cib, '2027-01-03', [[300000, false, null]]);
        $this->tx($cib, '2027-01-04', [[400000, false, $food]]);
        $this->tx($cib, '2027-01-05', [[2000000, false, $move]]);
        $this->tx($cib, '2027-02-02', [[777000, false, $salary]]);
        $this->tx($own, '2027-01-06', [[100000, false, $salary]]);

        $props = $this->props($this->admin, ['month' => '2027-01', 'account' => $cib->public_id]);
        $this->assertSame(5300000, $props['totals']['income_huf_minor']);
        $this->assertSame(5400000, $this->props($this->admin, ['month' => '2027-01'])['totals']['income_huf_minor']);
        $this->assertSame(6177000, $this->props($this->admin, ['month' => 'all'])['totals']['income_huf_minor']);
        $this->assertSame(5100000, $this->props($this->admin, ['month' => '2027-01', 'category' => $salary->id])['totals']['income_huf_minor']);
        $this->assertSame(300000, $this->props($this->admin, ['month' => '2027-01', 'category' => 'none'])['totals']['income_huf_minor']);
        $this->assertSame(0, $this->props($this->admin, ['month' => '2027-01', 'beneficiary' => $this->member->id])['totals']['income_huf_minor']);
    }

    public function test_member_income_total_excludes_hidden_and_delayed_parts(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $salary = Category::factory()->create(['type' => CategoryType::Income]);
        $cib = Account::factory()->for($this->admin)->create();
        $own = Account::factory()->for($this->member)->create();

        $this->tx($cib, '2027-01-03', [[1000, false, $salary], [50000, true, $salary]]);
        $this->tx($cib, '2027-01-04', [[90000, false, $salary]], ['visible_to_member_at' => '2027-01-12 00:00:00']);
        $this->tx($own, '2027-01-05', [[300, false, null]]);

        $this->travelTo('2027-01-11 06:00:01');

        $this->assertSame(1300, $this->props($this->member, ['month' => '2027-01'])['totals']['income_huf_minor']);
        $this->assertSame(1000 + 50000 + 90000 + 300, $this->props($this->admin, ['month' => '2027-01'])['totals']['income_huf_minor']);
    }

    public function test_type_filter_lists_only_items_with_a_matching_visible_part(): void
    {
        $food = Category::factory()->create(['type' => CategoryType::Expense]);
        $salary = Category::factory()->create(['type' => CategoryType::Income]);
        $move = Category::factory()->create(['type' => CategoryType::Transfer]);
        $account = Account::factory()->for($this->admin)->create();
        $expense = $this->tx($account, '2027-01-02', [[-1000, false, $food]]);
        $income = $this->tx($account, '2027-01-03', [[5000, false, $salary]]);
        $transfer = $this->tx($account, '2027-01-04', [[-2000, false, $move]]);
        $credit = $this->tx($account, '2027-01-05', [[300, false, null]]);
        $debit = $this->tx($account, '2027-01-06', [[-400, false, null]]);
        $query = ['month' => '2027-01'];

        $this->assertEqualsCanonicalizing([$income->public_id, $credit->public_id], $this->ids($this->admin, $query + ['type' => 'income']));
        $this->assertSame([$transfer->public_id], $this->ids($this->admin, $query + ['type' => 'transfer']));
        $this->assertEqualsCanonicalizing([$expense->public_id, $debit->public_id], $this->ids($this->admin, $query + ['type' => 'expense']));
        $this->assertCount(5, $this->ids($this->admin, $query + ['type' => 'bogus']));
        $this->assertSame('', $this->props($this->admin, $query + ['type' => 'bogus'])['filters']['type']);
        $this->assertSame('income', $this->props($this->admin, $query + ['type' => 'income'])['filters']['type']);
        $this->assertSame(0, $this->props($this->admin, $query + ['type' => 'transfer'])['totals']['spending_huf_minor']);
    }

    public function test_type_filter_combines_with_the_rule_filter(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $rule = $this->lidlRule();
        $refund = $this->lidl($account, '2027-01-05', 700);
        $this->lidl($account, '2027-01-06', -1000);

        $this->assertSame(
            [$refund->public_id],
            $this->ids($this->admin, ['rule' => $rule->id, 'month' => 'all', 'type' => 'income']),
        );
        $this->assertCount(2, $this->ids($this->admin, ['rule' => $rule->id, 'month' => 'all']));
    }

    public function test_category_filter_includes_children(): void
    {
        $food = Category::factory()->create(['name' => 'Élelmiszer']);
        $grocery = Category::factory()->create(['name' => 'Bolt', 'parent_id' => $food->id]);
        $fuel = Category::factory()->create(['name' => 'Üzemanyag']);
        $account = Account::factory()->for($this->admin)->create();
        $inParent = $this->tx($account, '2027-01-02', [[-1000, false, $food]]);
        $inChild = $this->tx($account, '2027-01-03', [[-2000, false, $grocery]]);
        $this->tx($account, '2027-01-04', [[-4000, false, $fuel]]);

        $this->assertEqualsCanonicalizing(
            [$inParent->public_id, $inChild->public_id],
            $this->ids($this->admin, ['month' => '2027-01', 'category' => $food->id]),
        );
        $this->assertSame([$inChild->public_id], $this->ids($this->admin, ['month' => '2027-01', 'category' => $grocery->id]));
        $this->assertSame(3000, $this->props($this->admin, ['month' => '2027-01', 'category' => $food->id])['totals']['spending_huf_minor']);
    }

    public function test_category_filter_totals_sum_only_the_matching_parts_and_rows_keep_all_parts(): void
    {
        $food = Category::factory()->create();
        $fuel = Category::factory()->create();
        $account = Account::factory()->for($this->admin)->create();
        $this->tx($account, '2027-01-02', [[-1000, false, $food], [-500, false, $fuel]]);

        $props = $this->props($this->admin, ['month' => '2027-01', 'category' => $food->id]);

        $this->assertSame(1000, $props['totals']['spending_huf_minor']);
        $this->assertCount(2, $props['transactions']['data'][0]['parts']);
    }

    public function test_none_lists_only_items_with_an_uncategorized_visible_part(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $food = Category::factory()->create();
        $cib = Account::factory()->for($this->admin)->create();
        $categorized = $this->tx($cib, '2027-01-02', [[-1000, false, $food]]);
        $open = $this->tx($cib, '2027-01-03', [[-2000, false, null]]);
        $mixed = $this->tx($cib, '2027-01-04', [[-300, false, $food], [-400, false, null]]);
        // Uncategorized only in a hidden part: not an uncategorized item for the member.
        $hiddenOnly = $this->tx($cib, '2027-01-05', [[-500, false, $food], [-600, true, null]]);

        $this->travelTo('2027-01-11 06:00:01');

        $this->assertEqualsCanonicalizing(
            [$open->public_id, $mixed->public_id],
            $this->ids($this->member, ['month' => '2027-01', 'category' => 'none']),
        );
        $this->assertEqualsCanonicalizing(
            [$open->public_id, $mixed->public_id, $hiddenOnly->public_id],
            $this->ids($this->admin, ['month' => '2027-01', 'category' => 'none']),
        );
        $this->assertNotContains($categorized->public_id, $this->ids($this->admin, ['category' => 'none', 'month' => '2027-01']));
        $this->assertSame(2000 + 400, $this->props($this->member, ['month' => '2027-01', 'category' => 'none'])['totals']['spending_huf_minor']);
    }

    public function test_month_all_spans_every_month_and_totals_follow(): void
    {
        $account = Account::factory()->for($this->admin)->create();
        $jan = $this->tx($account, '2027-01-02', [[-1000, false, null]]);
        $feb = $this->tx($account, '2027-02-02', [[-2000, false, null]]);
        $old = $this->tx($account, '2019-05-02', [[-4000, false, null]]);

        $props = $this->props($this->admin, ['month' => 'all']);

        $this->assertSame('all', $props['month']);
        $this->assertEqualsCanonicalizing(
            [$jan->public_id, $feb->public_id, $old->public_id],
            collect($props['transactions']['data'])->pluck('public_id')->all(),
        );
        $this->assertSame(7000, $props['totals']['spending_huf_minor']);
    }

    public function test_beneficiary_filter(): void
    {
        $account = Account::factory()->for($this->admin)->create();
        $shared = $this->tx($account, '2027-01-02', [[-1000, false, null]]);
        $mine = $this->tx($account, '2027-01-03', [[-2000, false, null]]);
        $hers = $this->tx($account, '2027-01-04', [[-4000, false, null]]);
        $mine->parts()->update(['beneficiary_user_id' => $this->admin->id]);
        $hers->parts()->update(['beneficiary_user_id' => $this->member->id]);

        $this->assertSame([$shared->public_id], $this->ids($this->admin, ['month' => '2027-01', 'beneficiary' => 'shared']));
        $this->assertSame([$mine->public_id], $this->ids($this->admin, ['month' => '2027-01', 'beneficiary' => $this->admin->id]));
        $this->assertSame(4000, $this->props($this->admin, ['month' => '2027-01', 'beneficiary' => $this->member->id])['totals']['spending_huf_minor']);
    }

    public function test_hidden_filter_is_admin_only(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $cib = Account::factory()->for($this->admin)->create();
        $secretAccount = Account::factory()->for($this->admin)->hidden()->create();
        $plain = $this->tx($cib, '2027-01-02', [[-1000, false, null]]);
        $partHidden = $this->tx($cib, '2027-01-03', [[-2000, false, null], [-4000, true, null]]);
        $onHiddenAccount = $this->tx($secretAccount, '2027-01-04', [[-8000, false, null]]);

        $this->travelTo('2027-01-11 06:00:01');

        $this->assertEqualsCanonicalizing(
            [$partHidden->public_id, $onHiddenAccount->public_id],
            $this->ids($this->admin, ['month' => '2027-01', 'hidden' => 1]),
        );
        $this->assertSame(
            2000 + 4000 + 8000,
            $this->props($this->admin, ['month' => '2027-01', 'hidden' => 1])['totals']['spending_huf_minor'],
        );

        // The member: `hidden` changes nothing.
        $plainProps = $this->props($this->member, ['month' => '2027-01']);
        $withHidden = $this->props($this->member, ['month' => '2027-01', 'hidden' => 1]);
        $this->assertSame($plainProps['transactions']['data'], $withHidden['transactions']['data']);
        $this->assertSame($plainProps['totals'], $withHidden['totals']);
        $this->assertSame($plainProps['filters'], $withHidden['filters']);
        $this->assertSame([$plain->public_id, $partHidden->public_id], array_reverse($this->ids($this->member, ['month' => '2027-01', 'hidden' => 1])));
    }

    public function test_uncategorized_count_ignores_items_the_member_cannot_see(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $food = Category::factory()->create();
        $cib = Account::factory()->for($this->admin)->create();
        $secretAccount = Account::factory()->for($this->admin)->hidden()->create();
        $own = Account::factory()->for($this->member)->create();

        $this->tx($cib, '2027-01-02', [[-1000, false, null], [-200, false, null]]);
        $this->tx($own, '2026-12-02', [[-1000, false, null]]);
        $this->tx($cib, '2027-01-03', [[-1000, true, null]]);
        $this->tx($secretAccount, '2027-01-04', [[-1000, false, null]]);
        $this->tx($cib, '2027-01-05', [[-1000, false, $food]]);
        $this->tx($cib, '2027-01-06', [[-1000, false, null]], ['visible_to_member_at' => '2027-01-12 00:00:00']);
        // Visible, but its only uncategorized part is hidden.
        $this->tx($cib, '2027-01-07', [[-500, false, $food], [-600, true, null]]);

        $this->travelTo('2027-01-11 06:00:01');

        // Two transactions: the two-part one counts once, the older month counts too.
        $this->assertSame(2, $this->props($this->member)['uncategorizedCount']);
        $this->assertSame(6, $this->props($this->admin)['uncategorizedCount']);
    }

    public function test_invalid_filter_values_fall_back_to_no_filter_and_unknown_category_is_empty(): void
    {
        $account = Account::factory()->for($this->admin)->create();
        $a = $this->tx($account, '2027-01-02', [[-1000, false, null]]);
        $b = $this->tx($account, '2027-01-03', [[-2000, false, null]]);
        $both = [$a->public_id, $b->public_id];

        $this->assertEqualsCanonicalizing($both, $this->ids($this->admin, ['month' => '2027-01', 'category' => 'abc']));
        $this->assertEqualsCanonicalizing($both, $this->ids($this->admin, ['month' => '2027-01', 'beneficiary' => 'nobody']));
        $this->assertEqualsCanonicalizing($both, $this->ids($this->admin, ['month' => '2027-01', 'hidden' => 'yes']));
        $this->assertSame([], $this->ids($this->admin, ['month' => '2027-01', 'category' => 999999]));
        $this->actingAs($this->admin)->get(route('transactions.index', ['month' => '2027-01', 'category' => 999999]))->assertOk();
    }

    public function test_account_filter_takes_a_public_id(): void
    {
        $this->travelTo('2027-01-11 06:00:01');
        $visible = Account::factory()->for($this->admin)->create();
        $hidden = Account::factory()->for($this->admin)->hidden()->create();
        $mine = $this->tx($visible, '2027-01-05', [[-100, false, null]]);

        $ids = fn (User $user, string $account) => collect($this->props($user, ['month' => '2027-01', 'account' => $account])['transactions']['data'])->pluck('public_id')->all();

        $this->assertSame([$mine->public_id], $ids($this->member, $visible->public_id));
        $this->assertSame($visible->public_id, $this->props($this->member, ['account' => $visible->public_id])['account']);
        $this->assertNull($this->props($this->member)['account']);

        foreach ([(string) $visible->id, 'abc', (string) Str::uuid()] as $bad) {
            $this->actingAs($this->member)->get(route('transactions.index', ['account' => $bad]))->assertNotFound();
            $this->actingAs($this->admin)->get(route('transactions.index', ['account' => $bad]))->assertNotFound();
        }

        $this->actingAs($this->member)->get(route('transactions.index', ['account' => $hidden->public_id]))->assertNotFound();
        $this->actingAs($this->admin)->get(route('transactions.index', ['account' => $hidden->public_id]))->assertOk();
    }

    public function test_member_props_carry_no_sequential_account_or_connection_ids(): void
    {
        $connection = BankConnection::factory()->for($this->member)->create(['valid_until' => now()->addDays(2)]);
        Account::factory()->for($this->member)->create(['bank_connection_id' => $connection->id]);
        Account::factory()->for($this->admin)->create();
        Account::factory()->for($this->admin)->hidden()->create();

        $walk = function (array $nodes, string $where) use (&$walk): void {
            foreach ($nodes as $node) {
                foreach (['id', 'accountId', 'connectionId'] as $key) {
                    $this->assertArrayNotHasKey($key, $node, $where);
                }
                if (isset($node['accounts'])) {
                    $walk($node['accounts'], "{$where}.accounts");
                }
            }
        };

        $transactions = $this->props($this->member);
        $this->assertArrayNotHasKey('accountId', $transactions);
        $this->assertCount(2, $transactions['accounts']);
        $walk($transactions['accounts'], 'transactions.accounts');

        $banks = $this->actingAs($this->member)->get(route('banks.index'))->assertOk()->viewData('page')['props'];
        $this->assertCount(1, $banks['connections']);
        $this->assertCount(1, $banks['bankAlerts']);
        $walk($banks['connections'], 'banks.connections');
        $walk($banks['bankAlerts'], 'bankAlerts');

        $publicIds = [
            ...array_column($transactions['accounts'], 'public_id'),
            ...array_column($banks['connections'], 'public_id'),
            ...array_column($banks['connections'][0]['accounts'], 'public_id'),
            ...array_column($banks['bankAlerts'], 'connectionPublicId'),
        ];
        $this->assertCount(5, $publicIds);
        foreach ($publicIds as $publicId) {
            $this->assertTrue(Str::isUuid($publicId));
        }
    }

    public function test_root_redirects_to_transactions(): void
    {
        $this->actingAs($this->member)->get('/')->assertRedirect(route('transactions.index'));
    }

    public function test_guests_are_sent_to_login_from_root(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    private function lidlRule(): CategorizationRule
    {
        return CategorizationRule::factory()->create(['pattern' => 'LIDL', 'sort' => 10]);
    }

    private function lidl(Account $account, string $bookedOn, int $amount = -1000, string $name = 'LIDL Budapest'): Transaction
    {
        return $this->tx($account, $bookedOn, [[$amount, false, null]], ['counterparty_name' => $name, 'counterparty_key' => 'LIDL']);
    }

    public function test_rule_filter_lists_only_matching_items(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $rule = $this->lidlRule();
        $lidl = $this->lidl($account, '2027-01-05');
        $this->tx($account, '2027-01-06', [[-500, false, null]], ['counterparty_name' => 'SPAR Győr', 'counterparty_key' => 'SPAR']);

        $props = $this->props($this->admin, ['rule' => $rule->id, 'month' => 'all']);

        $this->assertSame([$lidl->public_id], array_column($props['transactions']['data'], 'public_id'));
        $this->assertSame((string) $rule->id, $props['filters']['rule']);
    }

    public function test_rule_filter_props_carry_rule_total_and_counts(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $rule = $this->lidlRule();
        $a = $this->lidl($account, '2027-01-05');
        $b = $this->lidl($account, '2027-01-06');
        $manual = $this->lidl($account, '2027-01-07');
        $manual->parts()->update(['categorized_by' => CategorizedBy::Manual]);

        $props = $this->props($this->admin, ['rule' => $rule->id, 'month' => 'all']);

        $this->assertSame($rule->id, $props['rule_filter']['rule']['id']);
        $this->assertSame('LIDL', $props['rule_filter']['rule']['pattern']);
        $this->assertSame(3, $props['rule_filter']['total']);
        $counts = $props['rule_filter']['counts'];
        ksort($counts);
        $this->assertSame(['manual' => 1, 'this_rule' => 2], $counts);

        $byId = collect($props['transactions']['data'])->keyBy('public_id');
        $this->assertSame(['status' => 'this_rule', 'other_rule_id' => null], $byId[$a->public_id]['rule_match']);
        $this->assertSame('this_rule', $byId[$b->public_id]['rule_match']['status']);
        $this->assertSame('manual', $byId[$manual->public_id]['rule_match']['status']);
    }

    public function test_rule_filter_total_ignores_other_filters(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $rule = $this->lidlRule();
        $this->lidl($account, '2027-01-05');
        $this->lidl($account, '2026-11-05');

        $props = $this->props($this->admin, ['rule' => $rule->id]);

        $this->assertCount(1, $props['transactions']['data']);
        $this->assertSame(2, $props['rule_filter']['total']);
        $this->assertSame(['this_rule' => 2], $props['rule_filter']['counts']);
    }

    public function test_rule_filter_with_no_matches(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $rule = $this->lidlRule();
        $this->tx($account, '2027-01-06', [[-500, false, null]], ['counterparty_name' => 'SPAR Győr', 'counterparty_key' => 'SPAR']);

        $props = $this->props($this->admin, ['rule' => $rule->id, 'month' => 'all']);

        $this->assertSame(0, $props['rule_filter']['total']);
        $this->assertSame([], $props['rule_filter']['counts']);
        $this->assertSame([], $props['transactions']['data']);
        $this->assertSame(0, $props['totals']['spending_huf_minor']);
    }

    public function test_rule_filter_spending_counts_only_matches(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $rule = $this->lidlRule();
        $this->lidl($account, '2027-01-05', -1000);
        $this->tx($account, '2027-01-06', [[-7000, false, null]], ['counterparty_name' => 'SPAR Győr', 'counterparty_key' => 'SPAR']);

        $props = $this->props($this->admin, ['rule' => $rule->id, 'month' => 'all']);

        $this->assertSame(1000, $props['totals']['spending_huf_minor']);
    }

    public function test_rule_filter_keeps_rule_in_pagination_links(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $rule = $this->lidlRule();
        for ($i = 0; $i < 101; $i++) {
            $this->lidl($account, '2027-01-05');
        }

        $props = $this->props($this->admin, ['rule' => $rule->id, 'month' => 'all']);

        $this->assertStringContainsString('rule='.$rule->id, $props['transactions']['next_page_url']);
        $this->assertSame(101, $props['rule_filter']['total']);
    }

    public function test_invalid_or_missing_rule_is_404_for_admin(): void
    {
        $this->actingAs($this->admin)->get(route('transactions.index', ['rule' => 'abc']))->assertNotFound();
        $this->actingAs($this->admin)->get(route('transactions.index', ['rule' => '999999']))->assertNotFound();
    }

    public function test_member_rule_parameter_is_ignored(): void
    {
        $this->travelTo('2027-01-10 06:00:00');
        $account = Account::factory()->for($this->member)->create();
        $this->lidlRule();
        $this->lidl($account, '2027-01-05');
        $this->tx($account, '2027-01-06', [[-500, false, null]], ['counterparty_name' => 'SPAR Győr', 'counterparty_key' => 'SPAR']);

        foreach (['1', 'abc', '999999'] as $value) {
            $props = $this->props($this->member, ['rule' => $value, 'month' => 'all']);

            $this->assertNull($props['rule_filter']);
            $this->assertSame('', $props['filters']['rule']);
            $this->assertCount(2, $props['transactions']['data']);
            foreach ($props['transactions']['data'] as $row) {
                $this->assertArrayNotHasKey('rule_match', $row);
            }
        }
    }
}
