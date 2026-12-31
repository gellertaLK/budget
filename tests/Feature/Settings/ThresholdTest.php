<?php

namespace Tests\Feature\Settings;

use App\Enums\CategoryType;
use App\Enums\ThresholdScope;
use App\Models\Account;
use App\Models\Category;
use App\Models\SpendingThreshold;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Reports\MonthlySpending;
use App\Reports\ThresholdStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ArmsThresholds;
use Tests\TestCase;

class ThresholdTest extends TestCase
{
    use ArmsThresholds;
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Category $food;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
        $this->food = Category::factory()->create(['name' => 'Élelmiszer', 'type' => CategoryType::Expense, 'sort' => 10]);
    }

    private function threshold(User $user, ?Category $category = null, ThresholdScope $scope = ThresholdScope::Household, int $amount = 20000000): SpendingThreshold
    {
        return SpendingThreshold::factory()->create([
            'user_id' => $user->id,
            'category_id' => ($category ?? $this->food)->id,
            'scope' => $scope,
            'amount_huf_minor' => $amount,
        ]);
    }

    public function test_admin_and_member_can_create_update_and_delete_their_threshold(): void
    {
        foreach ([$this->admin, $this->member] as $user) {
            $this->actingAs($user)->post(route('thresholds.store'), [
                'category_id' => $this->food->id, 'amount' => 200000, 'scope' => 'household',
            ])->assertRedirect();

            $threshold = $user->thresholds()->firstOrFail();
            $this->assertSame(20000000, $threshold->amount_huf_minor);
            $this->assertSame(ThresholdScope::Household, $threshold->scope);

            $this->actingAs($user)->put(route('thresholds.update', $threshold), [
                'category_id' => $this->food->id, 'amount' => 150000, 'scope' => 'mine',
            ])->assertRedirect();

            $threshold->refresh();
            $this->assertSame(15000000, $threshold->amount_huf_minor);
            $this->assertSame(ThresholdScope::Mine, $threshold->scope);

            $this->actingAs($user)->delete(route('thresholds.destroy', $threshold))->assertRedirect();
            $this->assertSame(0, $user->thresholds()->count());
        }
    }

    public function test_updating_a_threshold_without_changing_it_is_not_a_duplicate(): void
    {
        $threshold = $this->threshold($this->member);

        $this->actingAs($this->member)->put(route('thresholds.update', $threshold), [
            'category_id' => $this->food->id, 'amount' => 100, 'scope' => 'household',
        ])->assertSessionHasNoErrors();
    }

    public function test_page_lists_only_own_thresholds_and_foreign_ids_are_404(): void
    {
        $this->travelTo('2027-01-15 10:00:00');
        $mine = $this->threshold($this->member);
        $theirs = $this->threshold($this->admin, scope: ThresholdScope::Mine);
        $other = Category::factory()->create(['name' => 'Bevétel', 'type' => CategoryType::Income]);
        $sub = Category::factory()->create(['parent_id' => $this->food->id, 'type' => CategoryType::Expense]);

        $this->actingAs($this->member)->get(route('thresholds.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/thresholds')
                ->has('thresholds', 1)
                ->where('thresholds.0.id', $mine->id)
                ->where('thresholds.0.category_name', 'Élelmiszer')
                ->where('warning_percent', 80)
                ->has('categories', 1)
                ->where('categories.0', ['id' => $this->food->id, 'name' => 'Élelmiszer']));

        $this->assertNotContains($other->id, array_column($this->props()['categories'], 'id'));
        $this->assertNotContains($sub->id, array_column($this->props()['categories'], 'id'));

        $payload = ['category_id' => $this->food->id, 'amount' => 5, 'scope' => 'household'];
        $this->actingAs($this->member)->put(route('thresholds.update', $theirs), $payload)->assertNotFound();
        $this->actingAs($this->member)->delete(route('thresholds.destroy', $theirs))->assertNotFound();
        $this->assertDatabaseHas('spending_thresholds', ['id' => $theirs->id]);
    }

    /** @return array<string, mixed> */
    private function props(): array
    {
        return $this->actingAs($this->member)->get(route('thresholds.edit'))->viewData('page')['props'];
    }

    public function test_validation(): void
    {
        $sub = Category::factory()->create(['parent_id' => $this->food->id, 'type' => CategoryType::Expense]);
        $income = Category::factory()->create(['type' => CategoryType::Income]);
        $this->threshold($this->member);

        $valid = ['category_id' => $this->food->id, 'amount' => 1000, 'scope' => 'mine'];
        $this->actingAs($this->member)->post(route('thresholds.store'), $valid)->assertSessionHasNoErrors();

        $cases = [
            'subcategory' => [['category_id' => $sub->id] + $valid, 'category_id'],
            'income' => [['category_id' => $income->id] + $valid, 'category_id'],
            'zero' => [['amount' => 0] + $valid, 'amount'],
            'too much' => [['amount' => 100000001] + $valid, 'amount'],
            'bad scope' => [['scope' => 'everyone'] + $valid, 'scope'],
        ];
        foreach ($cases as $name => [$payload, $field]) {
            $this->actingAs($this->member)->post(route('thresholds.store'), $payload)->assertSessionHasErrors($field, $name);
        }

        $this->actingAs($this->member)->post(route('thresholds.store'), ['scope' => 'household'] + $valid)
            ->assertSessionHasErrors(['category_id' => 'Erre a kategóriára ezzel a hatókörrel már van küszöböd.']);

        $this->actingAs($this->member)->post(route('thresholds.store'), ['amount' => 100000000, 'scope' => 'household'] + ['category_id' => Category::factory()->create(['type' => CategoryType::Expense])->id])
            ->assertSessionHasNoErrors();
    }

    public function test_warning_toggle(): void
    {
        $this->actingAs($this->member)->patch(route('thresholds.warning'), ['enabled' => false, 'percent' => 70])->assertRedirect();
        $this->assertNull($this->member->fresh()->threshold_warning_percent);

        $this->actingAs($this->member)->patch(route('thresholds.warning'), ['enabled' => true, 'percent' => 70])->assertRedirect();
        $this->assertSame(70, $this->member->fresh()->threshold_warning_percent);

        foreach ([49, 100] as $percent) {
            $this->actingAs($this->member)->patch(route('thresholds.warning'), ['enabled' => true, 'percent' => $percent])
                ->assertSessionHasErrors('percent');
        }
        $this->assertSame(70, $this->member->fresh()->threshold_warning_percent);
    }

    public function test_status_counts_the_current_month_by_scope_and_only_member_visible_amounts(): void
    {
        $this->travelTo('2027-01-15 10:00:00');
        $account = Account::factory()->for($this->admin)->create();
        $hiddenAccount = Account::factory()->for($this->admin)->hidden()->create();
        $sub = Category::factory()->create(['parent_id' => $this->food->id, 'type' => CategoryType::Expense]);
        $income = Category::factory()->create(['name' => 'Fizetés', 'type' => CategoryType::Income]);

        $part = function (Account $acc, string $date, int $amount, ?Category $cat, ?User $beneficiary = null, bool $hidden = false) {
            $tx = Transaction::factory()->forAccount($acc)->create([
                'booked_on' => $date, 'amount_minor' => $amount, 'amount_huf_minor' => $amount,
                'visible_to_member_at' => '2027-01-01 00:00:00',
            ]);
            TransactionPart::factory()->for($tx)->create([
                'amount_huf_minor' => $amount, 'category_id' => $cat?->id,
                'beneficiary_user_id' => $beneficiary?->id, 'is_hidden' => $hidden,
            ]);
        };
        $part($account, '2027-01-03', -100000, $this->food);
        $part($account, '2027-01-04', -50000, $sub, $this->member);
        $part($account, '2027-01-05', -30000, $sub, $this->admin);
        $part($account, '2027-01-06', -7000, $this->food, hidden: true);
        $part($hiddenAccount, '2027-01-07', -9000, $this->food);
        $part($account, '2026-12-31', -40000, $this->food);

        $household = $this->threshold($this->member, scope: ThresholdScope::Household);
        $mine = $this->threshold($this->member, scope: ThresholdScope::Mine);
        $inc = $this->threshold($this->member, $income);
        $adminHousehold = $this->threshold($this->admin);

        $month = CarbonImmutable::parse('2027-01-15');
        $rows = collect(ThresholdStatus::for($this->member, $month, new MonthlySpending))->keyBy('id');

        $this->assertCount(3, $rows);
        $this->assertSame(180000, $rows[$household->id]['spent_huf_minor']);
        $this->assertSame(50000, $rows[$mine->id]['spent_huf_minor']);
        $this->assertSame('mine', $rows[$mine->id]['scope']);
        $this->assertSame('Élelmiszer', $rows[$mine->id]['category_name']);
        $this->assertTrue($rows[$mine->id]['is_expense']);
        $this->assertFalse($rows[$inc->id]['is_expense']);
        $this->assertSame(0, $rows[$inc->id]['spent_huf_minor']);

        $adminRows = collect(ThresholdStatus::for($this->admin, $month, new MonthlySpending))->keyBy('id');
        $this->assertSame(196000, $adminRows[$adminHousehold->id]['spent_huf_minor']);
    }

    public function test_store_update_and_warning_check_thresholds(): void
    {
        $other = Category::factory()->create(['name' => 'Rezsi', 'type' => CategoryType::Expense, 'sort' => 20]);

        $this->armCrossedThreshold($this->admin);
        $this->actingAs($this->admin)->post(route('thresholds.store'), ['category_id' => $other->id, 'amount' => 5000, 'scope' => 'household'])->assertRedirect();
        $this->assertThresholdPushed($this->admin);

        $this->armCrossedThreshold($this->admin);
        $threshold = $this->admin->thresholds()->where('category_id', $other->id)->firstOrFail();
        $this->actingAs($this->admin)->put(route('thresholds.update', $threshold), ['category_id' => $other->id, 'amount' => 6000, 'scope' => 'household'])->assertRedirect();
        $this->assertThresholdPushed($this->admin);

        $this->armCrossedThreshold($this->admin);
        $this->actingAs($this->admin)->patch(route('thresholds.warning'), ['enabled' => true, 'percent' => 70])->assertRedirect();
        $this->assertThresholdPushed($this->admin);
    }

    public function test_page_uses_the_budapest_month_just_after_midnight(): void
    {
        // 2026-11-30 23:30 UTC is already 1 December in Budapest.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 23:30:00', 'UTC'));
        $account = Account::factory()->for($this->admin)->create();
        foreach (['2026-11-20' => -100000, '2026-12-01' => -30000] as $date => $amount) {
            $tx = Transaction::factory()->forAccount($account)->create([
                'booked_on' => $date, 'amount_minor' => $amount, 'amount_huf_minor' => $amount,
            ]);
            TransactionPart::factory()->for($tx)->create(['amount_huf_minor' => $amount, 'category_id' => $this->food->id]);
        }
        $this->threshold($this->admin);

        $rows = $this->actingAs($this->admin)->get(route('thresholds.edit'))->viewData('page')['props']['thresholds'];

        $this->assertSame(30000, $rows[0]['spent_huf_minor']);
    }
}
