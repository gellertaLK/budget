<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $this->get(route('login'))->assertOk();
    }

    public function test_users_can_authenticate_with_username(): void
    {
        $user = User::factory()->create(['username' => 'anna']);

        $this->post(route('login.store'), ['username' => 'Anna', 'password' => 'password'])
            ->assertRedirect(route('home', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_array_username_gets_a_validation_error_not_a_server_error(): void
    {
        $this->from(route('login'))
            ->post(route('login.store'), ['username' => ['x'], 'password' => 'secret'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_inactive_users_cannot_authenticate(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_registration_and_password_reset_routes_do_not_exist(): void
    {
        $this->assertFalse(Route::has('register'));
        $this->assertFalse(Route::has('password.request'));
    }

    public function test_password_confirmation_routes_do_not_exist(): void
    {
        $this->assertFalse(Route::has('password.confirm'));
        $this->assertFalse(Route::has('password.confirm.store'));
        $this->assertFalse(Route::has('password.confirmation'));

        $this->actingAs(User::factory()->create());
        $this->get('/user/confirm-password')->assertNotFound();
        $this->post('/user/confirm-password', ['password' => 'password'])->assertNotFound();
        $this->get('/user/confirmed-password-status')->assertNotFound();

        // Fortify's other routes are still there.
        $this->assertTrue(Route::has('login'));
        $this->assertTrue(Route::has('login.store'));
        $this->assertTrue(Route::has('logout'));
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->username, '127.0.0.1'])), amount: 5);

        // Not Laravel's English 429 page: the Hungarian message lands on the username field.
        $this->from(route('login'))->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'wrong-password',
        ])->assertStatus(303)->assertRedirect(route('login'))->assertSessionHasErrors('username');

        $this->assertMatchesRegularExpression(
            '/^Túl sok belépési kísérlet\. Próbáld újra \d+ másodperc múlva\.$/u',
            session('errors')->first('username'),
        );
        $this->assertGuest();
    }
}
