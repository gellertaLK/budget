<?php

namespace Tests\Feature;

use App\Enums\CategoryType;
use App\Enums\ThresholdScope;
use App\Models\Account;
use App\Models\Category;
use App\Models\SpendingThreshold;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OverviewTest extends TestCase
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
        $this->account = Account::factory()->for($this->admin)->create(['name' => 'Közös számla']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function part(Account $account, string $bookedOn, int $amount, ?Category $category, array $attributes = [], ?CarbonImmutable $visibleAt = null): void
    {
        $importedAt = CarbonImmutable::parse('2025-01-01 06:00:00');
        $tx = Transaction::factory()->forAccount($account)->create([
            'booked_on' => $bookedOn,
            'amount_minor' => $amount,
            'amount_huf_minor' => $amount,
            'imported_at' => $importedAt,
            'visible_to_member_at' => $visibleAt ?? Transaction::memberVisibleAt($account, $importedAt),
        ]);
        TransactionPart::factory()->for($tx)->create($attributes + ['amount_huf_minor' => $amount, 'category_id' => $category?->id]);
    }

    private function category(string $name, ?Category $parent = null, CategoryType $type = CategoryType::Expense): Category
    {
        return Category::factory()->create(['name' => $name, 'type' => $type, 'parent_id' => $parent?->id]);
    }

    /** @param  array<string, string>  $query */
    private function props(User $user, array $query = []): array
    {
        return $this->actingAs($user)->get(route('overview', $query))->assertOk()->viewData('page')['props'];
    }

    /** @return array<int, array<string, mixed>> keyed by category id */
    private function byId(array $props): array
    {
        return collect($props['categories'])->keyBy('id')->all();
    }

    public function test_root_renders_the_overview_for_both_users(): void
    {
        foreach ([$this->admin, $this->member] as $user) {
            $this->actingAs($user)->get('/')->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('overview'));
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_month_is_parsed_and_clamped(): void
    {
        $this->part($this->account, '2026-10-05', -1000, null);

        $this->assertSame('2027-01', $this->props($this->admin)['month']);
        $this->assertSame('2027-01', $this->props($this->admin, ['month' => 'nonsense'])['month']);
        $this->assertSame('2027-01', $this->props($this->admin, ['month' => '2027-05'])['month']);
        $this->assertSame('2026-10', $this->props($this->admin, ['month' => '2025-03'])['month']);
        $this->assertSame('2026-11', $this->props($this->admin, ['month' => '2026-11'])['month']);
    }

    public function test_prev_and_next_are_null_at_the_ends(): void
    {
        $this->part($this->account, '2026-10-05', -1000, null);

        $current = $this->props($this->admin);
        $this->assertSame('2026-12', $current['prev_month']);
        $this->assertNull($current['next_month']);
        $this->assertTrue($current['is_current']);

        $first = $this->props($this->admin, ['month' => '2026-10']);
        $this->assertNull($first['prev_month']);
        $this->assertSame('2026-11', $first['next_month']);
        $this->assertFalse($first['is_current']);
    }

    public function test_compare_defaults_to_prev(): void
    {
        $this->assertSame('prev', $this->props($this->admin, ['compare' => 'bogus'])['compare']);
        $this->assertSame('avg', $this->props($this->admin, ['compare' => 'avg'])['compare']);
    }

    public function test_prev_is_unavailable_when_the_previous_month_is_incomplete(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-09-03', -5000, $food);
        $later = Account::factory()->for($this->admin)->create();
        $this->part($later, '2026-11-15', -2000, $food);
        $this->part($this->account, '2026-11-03', -3000, $food);
        $this->part($this->account, '2026-12-03', -4000, $food);

        $nov = $this->props($this->admin, ['month' => '2026-11']);
        $this->assertFalse($nov['is_complete']);
        $this->assertFalse($nov['baseline']['available']);
        $this->assertNull($this->byId($nov)[$food->id]['baseline']);

        $dec = $this->props($this->admin, ['month' => '2026-12']);
        $this->assertTrue($dec['is_complete']);
        $this->assertFalse($dec['baseline']['available']);
        $this->assertNull($this->byId($dec)[$food->id]['baseline']);
    }

    public function test_prev_baseline_values_with_complete_months(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-11-01', -5000, $food);
        $this->part($this->account, '2026-12-03', -8000, $food);

        $props = $this->props($this->admin, ['month' => '2026-12']);
        $this->assertTrue($props['is_complete']);
        $this->assertSame(['available' => true, 'months' => 1], $props['baseline']);
        $this->assertSame(['id' => $food->id, 'name' => 'Élelmiszer', 'spent' => 8000, 'baseline' => 5000, 'thresholds' => []], $this->byId($props)[$food->id]);
    }

    public function test_year_is_unavailable_without_last_years_data(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-06-03', -5000, $food);

        $props = $this->props($this->admin, ['month' => '2026-12', 'compare' => 'year']);
        $this->assertFalse($props['baseline']['available']);

        $this->part($this->account, '2025-12-01', -7000, $food);
        $props = $this->props($this->admin, ['month' => '2026-12', 'compare' => 'year']);
        $this->assertTrue($props['baseline']['available']);
        $this->assertSame(7000, $this->byId($props)[$food->id]['baseline']);
    }

    public function test_avg_uses_complete_months_only_and_needs_three(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-08-01', -1000, $food);
        $this->part($this->account, '2026-09-01', -2000, $food);
        $this->part($this->account, '2026-10-01', -3001, $food);
        $later = Account::factory()->for($this->admin)->create();
        $this->part($later, '2026-09-20', -99999, $food);

        // Complete before 2027-01: only 2026-10, 2026-11, 2026-12 (the second account started 2026-09-20).
        $props = $this->props($this->admin, ['compare' => 'avg']);
        $this->assertSame(['available' => true, 'months' => 3], $props['baseline']);
        $this->assertSame(1000, $this->byId($props)[$food->id]['baseline']); // 3001 / 3 = 1000.33

        $props = $this->props($this->admin, ['month' => '2026-12', 'compare' => 'avg']);
        $this->assertSame(['available' => false, 'months' => 2], $props['baseline']);
        $this->assertSame([], $props['categories'], 'no spending in the month and no usable baseline');
    }

    public function test_categories_roll_up_and_sort_by_spent(): void
    {
        $food = $this->category('Élelmiszer');
        $bakery = $this->category('Pékség', $food);
        $fun = $this->category('Szórakozás');
        $gone = $this->category('Utazás');
        $salary = $this->category('Fizetés', null, CategoryType::Income);
        $this->part($this->account, '2026-11-01', -9000, $gone);
        $this->part($this->account, '2026-12-03', -3000, $food);
        $this->part($this->account, '2026-12-04', -2500, $bakery);
        $this->part($this->account, '2026-12-05', -6000, $fun);
        $this->part($this->account, '2026-12-06', -700, null);
        $this->part($this->account, '2026-12-07', 50000, $salary);

        $props = $this->props($this->admin, ['month' => '2026-12']);
        $this->assertSame(['expense' => 12200, 'income' => 50000], $props['totals']);
        $this->assertSame(
            [[$fun->id, 6000, 0], [$food->id, 5500, 0], [0, 700, 0], [$gone->id, 0, 9000]],
            array_map(fn ($c) => [$c['id'], $c['spent'], $c['baseline']], $props['categories']),
        );
        $this->assertSame('Besorolatlan', $this->byId($props)[0]['name']);
    }

    public function test_thresholds_are_only_the_viewers_own(): void
    {
        $food = $this->category('Élelmiszer');
        $this->part($this->account, '2026-12-03', -3000, $food, ['beneficiary_user_id' => $this->member->id]);
        SpendingThreshold::factory()->create(['user_id' => $this->admin->id, 'category_id' => $food->id, 'amount_huf_minor' => 10000]);
        SpendingThreshold::factory()->create(['user_id' => $this->member->id, 'category_id' => $food->id, 'amount_huf_minor' => 4000]);
        SpendingThreshold::factory()->create(['user_id' => $this->member->id, 'category_id' => $food->id, 'scope' => ThresholdScope::Mine, 'amount_huf_minor' => 2000]);

        $admin = $this->props($this->admin, ['month' => '2026-12']);
        $this->assertSame([['scope' => 'household', 'amount' => 10000, 'spent' => 3000]], $this->byId($admin)[$food->id]['thresholds']);
        $this->assertSame(80, $admin['warning_percent']);

        $member = $this->props($this->member, ['month' => '2026-12']);
        $this->assertSame([
            ['scope' => 'household', 'amount' => 4000, 'spent' => 3000],
            ['scope' => 'mine', 'amount' => 2000, 'spent' => 3000],
        ], $this->byId($member)[$food->id]['thresholds']);
    }

    public function test_member_never_sees_hidden_or_delayed_amounts(): void
    {
        $food = $this->category('Élelmiszer');
        $secret = $this->category('Titkos kategória');
        $hiddenAccount = Account::factory()->for($this->admin)->hidden()->create(['name' => 'Titkos számla']);
        $this->part($this->account, '2026-11-01', -1000, $food);
        $this->part($this->account, '2026-12-02', -2000, $food);
        $this->part($this->account, '2026-12-03', -4000, $food, ['is_hidden' => true]);
        $this->part($this->account, '2026-12-04', -8000, $food, [], CarbonImmutable::parse('2027-01-11 06:00:00'));
        $this->part($hiddenAccount, '2026-12-05', -16000, $secret);
        $this->part($hiddenAccount, '2026-12-20', -500, $food);

        $admin = $this->props($this->admin, ['month' => '2026-12']);
        $this->assertSame(30500, $admin['totals']['expense']);
        $this->assertFalse($admin['is_complete'], 'hidden account started in december');

        $member = $this->props($this->member, ['month' => '2026-12']);
        $this->assertSame(['expense' => 2000, 'income' => 0], $member['totals']);
        $this->assertTrue($member['is_complete']);
        $this->assertSame([['id' => $food->id, 'name' => 'Élelmiszer', 'spent' => 2000, 'baseline' => 1000, 'thresholds' => []]], $member['categories']);
        $this->assertStringNotContainsString('Titkos', json_encode($member));
    }
}
