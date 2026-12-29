<?php

namespace Tests\Feature\Banking;

use App\Banking\BankSync;
use App\Enums\ConnectionStatus;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\User;
use App\Notifications\BankConnectionExpired;
use App\Notifications\BankSyncFailing;
use App\Notifications\ConsentExpiringSoon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use RuntimeException;
use Tests\Concerns\FakesEnableBanking;
use Tests\TestCase;

class BankNotificationsTest extends TestCase
{
    use FakesEnableBanking;
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
        CarbonImmutable::setTestNow('2027-03-10 10:00:00');
        $this->travelTo(now());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function connection(User $owner, array $attrs = []): BankConnection
    {
        $connection = BankConnection::factory()->create($attrs + ['user_id' => $owner->id]);
        Account::factory()->create([
            'user_id' => $owner->id,
            'bank_connection_id' => $connection->id,
            'provider_uid' => 'uid-'.$connection->id,
        ]);

        return $connection;
    }

    private function sync(BankConnection $connection): void
    {
        $this->app->make(BankSync::class)->syncConnection($connection, CarbonImmutable::now());
    }

    private function failSync(): void
    {
        Http::fake(['api.enablebanking.com/*' => Http::response(['error' => 'ASPSP_ERROR'], 400)]);
    }

    public function test_reminders_go_out_once_at_10_and_3_days(): void
    {
        Notification::fake();
        $connection = $this->connection($this->member, ['valid_until' => now()->addDays(10)]);

        $this->artisan('budget:remind-consents')->expectsOutputToContain('1 emlékeztető')->assertSuccessful();
        Notification::assertSentToTimes($this->member, ConsentExpiringSoon::class, 1);

        $this->artisan('budget:remind-consents')->expectsOutputToContain('0 emlékeztető')->assertSuccessful();
        Notification::assertSentToTimes($this->member, ConsentExpiringSoon::class, 1);

        $this->travelTo(now()->addDays(7));
        $this->artisan('budget:remind-consents')->assertSuccessful();
        Notification::assertSentToTimes($this->member, ConsentExpiringSoon::class, 2);
        Notification::assertNotSentTo($this->admin, ConsentExpiringSoon::class);
        $this->assertNotNull($connection->refresh()->reminded_3_at);
    }

    public function test_both_thresholds_due_sends_only_the_three_day_reminder(): void
    {
        Notification::fake();
        $connection = $this->connection($this->member, ['valid_until' => now()->addDays(2)]);

        $this->artisan('budget:remind-consents')->assertSuccessful();

        Notification::assertSentToTimes($this->member, ConsentExpiringSoon::class, 1);
        Notification::assertSentTo($this->member, ConsentExpiringSoon::class, fn ($n): bool => $n->days === 2);
        $connection->refresh();
        $this->assertNotNull($connection->reminded_10_at);
        $this->assertNotNull($connection->reminded_3_at);
    }

    public function test_reminders_skip_far_expired_inactive_and_open_ended_connections(): void
    {
        Notification::fake();
        $this->connection($this->member, ['valid_until' => now()->addDays(11)]);
        $this->connection($this->member, ['valid_until' => now()->subDay()]);
        $this->connection($this->member, ['valid_until' => null]);
        $this->connection($this->member, ['valid_until' => now()->addDays(2), 'status' => ConnectionStatus::Expired]);

        $this->artisan('budget:remind-consents')->expectsOutputToContain('0 emlékeztető')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_sync_failure_notifies_once_at_third_failure(): void
    {
        Notification::fake();
        $connection = $this->connection($this->member);
        $this->failSync();

        for ($i = 0; $i < 4; $i++) {
            $this->sync($connection->refresh());
        }

        Notification::assertSentToTimes($this->member, BankSyncFailing::class, 1);
        Notification::assertSentToTimes($this->admin, BankSyncFailing::class, 1);
    }

    public function test_expiry_notifies_owner_and_admin_once(): void
    {
        Notification::fake();
        $connection = $this->connection($this->member);
        Http::fake(['api.enablebanking.com/*' => Http::response(['error' => 'EXPIRED_SESSION'], 401)]);

        $this->sync($connection);
        $connection->update(['status' => ConnectionStatus::Active]);
        $this->sync($connection->refresh());

        Notification::assertSentToTimes($this->member, BankConnectionExpired::class, 1);
        Notification::assertSentToTimes($this->admin, BankConnectionExpired::class, 1);
        $this->assertNotNull($connection->refresh()->expired_notified_at);
    }

    public function test_admin_connection_problems_never_reach_member(): void
    {
        Notification::fake();
        $connection = $this->connection($this->admin);
        Http::fake(['api.enablebanking.com/*' => Http::response(['error' => 'EXPIRED_SESSION'], 401)]);

        $this->sync($connection);

        Notification::assertSentToTimes($this->admin, BankConnectionExpired::class, 1);
        Notification::assertNotSentTo($this->member, BankConnectionExpired::class);
        Notification::assertNothingSentTo($this->member);

        $props = $this->actingAs($this->member)->get('/banks')->viewData('page')['props'];
        $this->assertSame([], $props['bankAlerts']);
    }

    public function test_failing_push_does_not_break_sync_and_still_marks_notified(): void
    {
        Log::spy();
        $this->app->bind(WebPushChannel::class, fn () => new class
        {
            public function send(): void
            {
                throw new RuntimeException('push down');
            }
        });
        $connection = $this->connection($this->member);
        Http::fake(['api.enablebanking.com/*' => Http::response(['error' => 'EXPIRED_SESSION'], 401)]);

        $this->sync($connection);

        $connection->refresh();
        $this->assertSame(ConnectionStatus::Expired, $connection->status);
        $this->assertNotNull($connection->expired_notified_at);
        Log::shouldHaveReceived('warning')->with('Bank notification failed.', \Mockery::type('array'));
    }

    public function test_failing_push_in_reminder_command_still_marks_and_continues(): void
    {
        $this->app->bind(WebPushChannel::class, fn () => new class
        {
            public function send(): void
            {
                throw new RuntimeException('push down');
            }
        });
        $a = $this->connection($this->member, ['valid_until' => now()->addDays(5)]);
        $b = $this->connection($this->admin, ['valid_until' => now()->addDays(5)]);

        $this->artisan('budget:remind-consents')->assertSuccessful();

        $this->assertNotNull($a->refresh()->reminded_10_at);
        $this->assertNotNull($b->refresh()->reminded_10_at);
    }

    public function test_bank_alerts_prop_lists_expiring_and_failing(): void
    {
        $expiring = $this->connection($this->member, ['valid_until' => now()->addDays(4)]);
        $failing = $this->connection($this->member, ['consecutive_failures' => 3]);
        $expired = $this->connection($this->member, ['status' => ConnectionStatus::Expired, 'consecutive_failures' => 5]);
        $this->connection($this->member, ['valid_until' => now()->addDays(30)]);
        $this->connection($this->member, ['status' => ConnectionStatus::Revoked, 'valid_until' => now()->addDay()]);

        $alerts = collect($this->actingAs($this->member)->get('/banks')->viewData('page')['props']['bankAlerts'])
            ->keyBy('connectionPublicId');

        $this->assertCount(3, $alerts);
        $this->assertSame('expiring', $alerts[$expiring->public_id]['kind']);
        $this->assertSame(4, $alerts[$expiring->public_id]['daysLeft']);
        $this->assertSame('failing', $alerts[$failing->public_id]['kind']);
        $this->assertSame('expired', $alerts[$expired->public_id]['kind']);
    }

    public function test_member_alert_prop_never_contains_admin_connections_and_no_internal_fields(): void
    {
        $this->connection($this->admin, ['status' => ConnectionStatus::Expired]);
        $mine = $this->connection($this->member, ['valid_until' => now()->addDays(2), 'last_error' => 'SECRET_CODE']);

        $response = $this->actingAs($this->member)->get('/banks');
        $alerts = $response->viewData('page')['props']['bankAlerts'];

        $this->assertCount(1, $alerts);
        $this->assertSame(
            ['aspspName', 'connectionPublicId', 'daysLeft', 'kind', 'ownerName', 'validUntil'],
            collect(array_keys($alerts[0]))->sort()->values()->all(),
        );
        $this->assertSame($mine->public_id, $alerts[0]['connectionPublicId']);
        $this->assertStringNotContainsString('SECRET_CODE', json_encode($alerts));
    }

    public function test_admin_sees_member_connection_alert_with_owner_name(): void
    {
        $this->connection($this->member, ['valid_until' => now()->addDays(2)]);
        $this->connection($this->admin, ['status' => ConnectionStatus::Expired]);

        $alerts = $this->actingAs($this->admin)->get('/banks')->viewData('page')['props']['bankAlerts'];

        $this->assertCount(2, $alerts);
        $this->assertContains($this->member->name, array_column($alerts, 'ownerName'));
    }

    public function test_guest_gets_no_alerts(): void
    {
        $this->assertSame([], $this->get('/login')->viewData('page')['props']['bankAlerts']);
    }

    public function test_days_left_counts_budapest_calendar_days(): void
    {
        $c = new BankConnection(['valid_until' => CarbonImmutable::parse('2027-03-12 23:30:00', 'UTC')]);

        // 2027-03-13 00:30 in Budapest.
        $this->assertSame(3, $c->daysLeft(CarbonImmutable::parse('2027-03-09 23:30:00', 'UTC')));
        $this->assertNull((new BankConnection)->daysLeft(CarbonImmutable::now()));
    }

    public function test_remind_command_is_scheduled_daily_at_nine(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($e): bool => str_contains($e->command, 'budget:remind-consents'));

        $this->assertNotNull($event);
        $this->assertSame('0 9 * * *', $event->expression);
        $this->assertSame('Europe/Budapest', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(60, $event->expiresAt);
        $this->assertSame('/proc/1/fd/1', $event->output);
        $this->assertTrue($event->shouldAppendOutput);
    }

    /** @return array<string, mixed> */
    private function pushArray(\Illuminate\Notifications\Notification $n): array
    {
        $array = $n->toWebPush($this->member, $n)->toArray();
        json_encode($array, JSON_THROW_ON_ERROR);

        return $array;
    }

    public function test_push_texts_are_valid_utf8_and_exact(): void
    {
        $c = BankConnection::factory()->create(['user_id' => $this->member->id, 'aspsp_name' => 'CIB Bank']);

        $a = $this->pushArray(new ConsentExpiringSoon($c, 4));
        $this->assertSame('CIB Bank: a hozzáférés 4 nap múlva lejár. Kösd be újra a Bankok oldalon.', $a['body']);
        $this->assertSame('Budget', $a['title']);
        $this->assertSame('/banks', $a['data']['url']);

        $a = $this->pushArray(new ConsentExpiringSoon($c, 0));
        $this->assertSame('CIB Bank: a hozzáférés ma lejár. Kösd be újra a Bankok oldalon.', $a['body']);

        $a = $this->pushArray(new BankConnectionExpired($c));
        $this->assertSame('CIB Bank: a hozzáférés lejárt, a lekérés szünetel. Kösd be újra.', $a['body']);
        $this->assertSame('Budget', $a['title']);
        $this->assertSame('/banks', $a['data']['url']);

        $a = $this->pushArray(new BankSyncFailing($c));
        $this->assertSame('CIB Bank: a lekérés háromszor egymás után nem sikerült.', $a['body']);
        $this->assertSame('Budget', $a['title']);
        $this->assertSame('/banks', $a['data']['url']);
    }

    public function test_visible_to_scope_admin_sees_all_member_only_own(): void
    {
        $mine = $this->connection($this->member);
        $theirs = $this->connection($this->admin);

        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], BankConnection::query()->visibleTo($this->admin)->pluck('id')->all());
        $this->assertSame([$mine->id], BankConnection::query()->visibleTo($this->member)->pluck('id')->all());
    }
}
