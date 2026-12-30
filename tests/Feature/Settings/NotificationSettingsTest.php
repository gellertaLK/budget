<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Notifications\TestPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_store_and_delete_a_push_subscription(): void
    {
        $user = User::factory()->create();
        $payload = [
            'endpoint' => 'https://push.example.test/abc',
            'keys' => ['p256dh' => 'key', 'auth' => 'secret'],
            'content_encoding' => 'aes128gcm',
        ];

        $this->actingAs($user)->post(route('push-subscriptions.store'), $payload)->assertRedirect();
        $this->assertSame(1, $user->pushSubscriptions()->count());

        $this->actingAs($user)->delete(route('push-subscriptions.destroy'), ['endpoint' => $payload['endpoint']])->assertRedirect();
        $this->assertSame(0, $user->pushSubscriptions()->count());
    }

    public function test_test_push_is_sent_to_the_current_user_only(): void
    {
        Notification::fake();
        [$me, $other] = User::factory()->count(2)->create();

        $this->actingAs($me)->post(route('push-test'))->assertRedirect();

        Notification::assertSentTo($me, TestPush::class);
        Notification::assertNotSentTo($other, TestPush::class);
    }

    public function test_subscription_requires_valid_endpoint_and_keys(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('notifications.edit'))
            ->post(route('push-subscriptions.store'), [
                'endpoint' => 'https://push.example.test/abc',
                'keys' => ['p256dh' => 'key'],
            ])
            ->assertRedirect(route('notifications.edit'))
            ->assertSessionHasErrors('keys.auth');

        $this->assertSame(0, $user->pushSubscriptions()->count());
    }

    public function test_settings_page_shares_the_vapid_public_key(): void
    {
        config(['webpush.vapid.public_key' => 'PUB']);

        $this->actingAs(User::factory()->create())
            ->get(route('notifications.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/notifications')
                ->where('vapidPublicKey', 'PUB'),
            );
    }

    public function test_settings_page_carries_the_new_items_switch(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('notifications.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/notifications')
                ->where('notifyNewTransactions', true));
    }

    public function test_user_turns_the_new_items_push_off_and_on(): void
    {
        [$me, $other] = User::factory()->count(2)->create();

        $this->actingAs($me)->from(route('notifications.edit'))
            ->patch(route('notifications.update'), ['notify_new_transactions' => false])
            ->assertRedirect(route('notifications.edit'));
        $this->assertFalse($me->refresh()->notify_new_transactions);
        $this->assertTrue($other->refresh()->notify_new_transactions);

        $this->actingAs($me)->patch(route('notifications.update'), ['notify_new_transactions' => true])->assertRedirect();
        $this->assertTrue($me->refresh()->notify_new_transactions);

        $this->actingAs($me)->from(route('notifications.edit'))
            ->patch(route('notifications.update'), ['notify_new_transactions' => 'nope'])
            ->assertSessionHasErrors('notify_new_transactions');
        $this->assertTrue($me->refresh()->notify_new_transactions);
    }
}
