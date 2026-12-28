<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorResponsesTest extends TestCase
{
    use RefreshDatabase;

    /** The CSRF middleware skips its check while unit tests run; this copy always checks. */
    private function enforceCsrf(): void
    {
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_csrf_mismatch_redirects_back_with_a_hungarian_toast_and_a_fresh_token(): void
    {
        $this->enforceCsrf();
        $user = User::factory()->create();
        $page = route('transactions.index');

        $this->actingAs($user)
            ->from($page)
            ->post(route('logout'), ['_token' => 'stale'], ['X-Inertia' => 'true'])
            ->assertStatus(303)
            ->assertRedirect($page)
            ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'A munkamenet lejárt, próbáld újra.']);
        $this->assertAuthenticatedAs($user);

        // The page the redirect lands on hands out the current token, so the next tap goes through.
        $token = session()->token();
        $this->get($page)->assertOk()->assertCookie('XSRF-TOKEN', $token);

        $this->from($page)
            ->post(route('logout'), ['_token' => $token])
            ->assertRedirect(url('/'))
            ->assertInertiaFlashMissing('toast');
        $this->assertGuest();
    }

    public function test_csrf_mismatch_keeps_json_responses_for_json_clients(): void
    {
        $this->enforceCsrf();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('logout'), ['_token' => 'stale'])
            ->assertStatus(419);
    }
}
