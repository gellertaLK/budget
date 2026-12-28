<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_validation_messages_are_hungarian(): void
    {
        $this->post(route('login.store'), ['username' => '', 'password' => ''])
            ->assertSessionHasErrors(['username' => 'A felhasználónév megadása kötelező.']);
    }

    public function test_framework_error_pages_are_hungarian(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/nincs-ilyen-oldal')->assertNotFound()->assertSee('Nem található');
        $this->get(route('admin.users.index'))->assertForbidden()->assertSee('Hozzáférés megtagadva');
    }

    public function test_shared_user_props_expose_admin_flag_only(): void
    {
        $this->actingAs(User::factory()->admin()->create(['username' => 'boss']))
            ->get(route('transactions.index'))
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.username', 'boss')
                ->where('auth.user.is_admin', true)
                ->missing('auth.user.password')
                ->missing('auth.user.created_at'));
    }
}
