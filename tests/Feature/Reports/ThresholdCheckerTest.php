<?php

namespace Tests\Feature\Reports;

use App\Enums\CategoryType;
use App\Enums\ThresholdScope;
use App\Models\Account;
use App\Models\Category;
use App\Models\SpendingThreshold;
use App\Models\ThresholdNotification;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Notifications\ThresholdReached;
use App\Reports\ThresholdChecker;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ThresholdCheckerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Account $account;

    private Category $food;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 12:00:00');
        Notification::fake();

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
        $this->account = Account::factory()->for($this->admin)->create();
        $this->food = Category::factory()->create(['name' => 'Élelmiszer', 'type' => CategoryType::Expense]);
    }

    /** @param  array<string, mixed>  $partAttributes */
    private function spend(int $ft, string $bookedOn = '2026-12-10', array $partAttributes = [], ?CarbonImmutable $importedAt = null): TransactionPart
    {
        $importedAt ??= CarbonImmutable::parse('2026-12-01 06:00:00');
        $tx = Transaction::factory()->forAccount($this->account)->create([
            'booked_on' => $bookedOn,
            'amount_minor' => -$ft * 100,
            'amount_huf_minor' => -$ft * 100,
            'imported_at' => $importedAt,
            'visible_to_member_at' => Transaction::memberVisibleAt($this->account, $importedAt),
        ]);

        return TransactionPart::factory()->for($tx)->create($partAttributes + [
            'amount_huf_minor' => -$ft * 100,
            'category_id' => $this->food->id,
        ]);
    }

    private function threshold(User $user, int $limitFt = 1000, ThresholdScope $scope = ThresholdScope::Household): SpendingThreshold
    {
        return SpendingThreshold::factory()->create([
            'user_id' => $user->id,
            'category_id' => $this->food->id,
            'scope' => $scope,
            'amount_huf_minor' => $limitFt * 100,
        ]);
    }

    private function check(): int
    {
        return app(ThresholdChecker::class)->run();
    }

    private function sentKinds(User $user): array
    {
        return Notification::sent($user, ThresholdReached::class)->map(fn (ThresholdReached $n) => $n->kind)->values()->all();
    }

    public function test_warning_then_exceeded_each_once_per_month(): void
    {
        $this->threshold($this->admin);

        $this->spend(700);
        $this->assertSame(0, $this->check());

        $this->spend(100);
        $this->assertSame(1, $this->check());
        $this->assertSame(0, $this->check());
        $this->assertSame(['warning'], $this->sentKinds($this->admin));

        $this->spend(300);
        $this->assertSame(1, $this->check());
        $this->assertSame(0, $this->check());
        $this->assertSame(['warning', 'exceeded'], $this->sentKinds($this->admin));
    }

    public function test_exactly_the_limit_is_a_warning_not_exceeded(): void
    {
        $this->threshold($this->admin);
        $this->spend(1000);

        $this->check();

        $this->assertSame(['warning'], $this->sentKinds($this->admin));
    }

    public function test_jumping_past_the_limit_sends_only_exceeded_and_no_later_warning(): void
    {
        $this->threshold($this->admin);
        $part = $this->spend(1500);

        $this->assertSame(1, $this->check());
        $this->assertSame(['exceeded'], $this->sentKinds($this->admin));

        $part->update(['amount_huf_minor' => -85000]);
        $this->assertSame(0, $this->check());
        $this->assertSame(['exceeded'], $this->sentKinds($this->admin));
        $this->assertSame(2, ThresholdNotification::query()->count());
    }

    public function test_drop_and_recross_or_raised_limit_sends_nothing_new_that_month(): void
    {
        $threshold = $this->threshold($this->admin);
        $part = $this->spend(1500);
        $this->check();

        $part->update(['amount_huf_minor' => -10000]);
        $this->check();
        $part->update(['amount_huf_minor' => -150000]);
        $this->check();

        $threshold->update(['amount_huf_minor' => 300000]);
        $part->update(['amount_huf_minor' => -270000]);
        $this->check();
        $part->update(['amount_huf_minor' => -350000]);
        $this->check();

        $this->assertSame(['exceeded'], $this->sentKinds($this->admin));
    }

    public function test_new_month_starts_fresh(): void
    {
        $this->threshold($this->admin);
        $this->spend(1500);
        $this->assertSame(1, $this->check());

        $this->travelTo('2027-01-05 12:00:00');
        $this->spend(1500, '2027-01-03');

        $this->assertSame(1, $this->check());
        $this->assertSame(['exceeded', 'exceeded'], $this->sentKinds($this->admin));
    }

    public function test_warning_off_sends_only_exceeded(): void
    {
        $this->admin->update(['threshold_warning_percent' => null]);
        $this->threshold($this->admin);

        $this->spend(900);
        $this->assertSame(0, $this->check());

        $this->spend(200);
        $this->assertSame(1, $this->check());
        $this->assertSame(['exceeded'], $this->sentKinds($this->admin));
    }

    public function test_a_custom_warning_percent_is_used(): void
    {
        $this->admin->update(['threshold_warning_percent' => 50]);
        $this->threshold($this->admin);
        $this->spend(500);

        $this->assertSame(1, $this->check());
        $this->assertSame(['warning'], $this->sentKinds($this->admin));
    }

    public function test_member_push_uses_visible_amount_only(): void
    {
        $this->threshold($this->member);
        $this->threshold($this->admin);
        $this->spend(500);
        $this->spend(800, partAttributes: ['is_hidden' => true]);

        $this->check();

        $this->assertSame([], $this->sentKinds($this->member));
        $this->assertSame(['exceeded'], $this->sentKinds($this->admin));

        $this->spend(600);
        $this->check();

        Notification::assertSentTo($this->member, ThresholdReached::class, fn (ThresholdReached $n) => $n->kind === 'exceeded' && $n->spent === 110000);
    }

    public function test_delayed_rows_count_once_visible(): void
    {
        $this->threshold($this->member);
        $this->spend(1500, importedAt: CarbonImmutable::now()->subHour());

        $this->assertSame(0, $this->check());

        $this->travel(25)->hours();

        $this->assertSame(1, $this->check());
        $this->assertSame(['exceeded'], $this->sentKinds($this->member));
    }

    public function test_mine_scope_label_and_sum(): void
    {
        $this->threshold($this->admin, 1000, ThresholdScope::Mine);
        $this->spend(1200, partAttributes: ['beneficiary_user_id' => $this->member->id]);
        $this->assertSame(0, $this->check());

        $this->spend(1100, partAttributes: ['beneficiary_user_id' => $this->admin->id]);
        $this->assertSame(1, $this->check());

        Notification::assertSentTo($this->admin, ThresholdReached::class, fn (ThresholdReached $n) => $n->label === 'Élelmiszer (saját)' && $n->spent === 110000);
    }

    public function test_records_sent_even_without_subscription(): void
    {
        $threshold = $this->threshold($this->admin);
        $this->spend(1500);

        $this->check();

        $this->assertSame(
            ['exceeded', 'warning'],
            $threshold->notifications()->where('month', '2026-12')->orderBy('kind')->pluck('kind')->all(),
        );
    }

    public function test_inactive_users_are_skipped(): void
    {
        $this->admin->update(['is_active' => false]);
        $this->threshold($this->admin);
        $this->spend(1500);

        $this->assertSame(0, $this->check());
    }

    public function test_a_non_expense_category_sends_nothing(): void
    {
        $this->threshold($this->admin);
        $this->spend(1500);
        $this->food->update(['type' => CategoryType::Income]);

        $this->assertSame(0, $this->check());
    }

    public function test_exact_copy_and_url(): void
    {
        $this->threshold($this->admin, 300000);
        $this->spend(241300);
        $this->check();

        Notification::assertSentTo($this->admin, ThresholdReached::class, function (ThresholdReached $n): bool {
            $message = $n->toWebPush($this->admin, $n);
            $payload = $message->toArray();

            return $n->kind === 'warning'
                && $payload['title'] === 'Budget'
                && $payload['body'] === 'Élelmiszer: a havi célösszeg 80%-ánál jársz (241 300 Ft / 300 000 Ft)'
                && $payload['data']['url'] === '/?month=2026-12';
        });

        $this->spend(100000);
        $this->check();

        Notification::assertSentTo($this->admin, ThresholdReached::class, function (ThresholdReached $n): bool {
            $payload = $n->toWebPush($this->admin, $n)->toArray();

            return $n->kind === 'exceeded'
                && $payload['body'] === 'Élelmiszer: túllépted a havi célösszeget (341 300 Ft / 300 000 Ft)'
                && $payload['data']['url'] === '/?month=2026-12';
        });
    }

    public function test_a_failure_is_reported_not_thrown(): void
    {
        Exceptions::fake();
        $this->threshold($this->admin);

        $this->spend(1500);
        // The bookkeeping table is gone (rolled back with the test transaction), so recording fails.
        Schema::drop('threshold_notifications');

        $this->assertSame(0, $this->check());
        Exceptions::assertReported(QueryException::class);
    }

    public function test_format_huf(): void
    {
        $this->assertSame('241 300 Ft', Money::formatHuf(24130000));
        $this->assertSame('1 Ft', Money::formatHuf(50));
        $this->assertSame('0 Ft', Money::formatHuf(49));
        $this->assertSame('-890 Ft', Money::formatHuf(-89000));
        $this->assertSame('-1 Ft', Money::formatHuf(-50));
        $this->assertSame('0 Ft', Money::formatHuf(-49));
        $this->assertSame('1 234 567 Ft', Money::formatHuf(123456700));
    }

    public function test_check_command_prints_the_count_and_is_scheduled_hourly(): void
    {
        $this->threshold($this->admin);
        $this->spend(1500);

        $this->artisan('budget:check-thresholds')->expectsOutput('1 értesítés')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'budget:check-thresholds'));
        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }
}
