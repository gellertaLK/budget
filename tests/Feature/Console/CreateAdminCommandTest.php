<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_admin(): void
    {
        $this->artisan('app:create-admin', [
            '--name' => 'Gellért',
            '--username' => 'gellert',
            '--password' => 'Titkos-jelszo-123',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', ['username' => 'gellert', 'is_admin' => true, 'is_active' => true]);
    }

    public function test_command_rejects_duplicate_username(): void
    {
        User::factory()->create(['username' => 'gellert']);

        $this->artisan('app:create-admin', [
            '--name' => 'Másik',
            '--username' => 'gellert',
            '--password' => 'Titkos-jelszo-123',
        ])->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_command_lowercases_username_and_user_can_log_in(): void
    {
        $this->artisan('app:create-admin', [
            '--name' => 'Gellért',
            '--username' => 'Gellert',
            '--password' => 'Titkos-jelszo-123',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', ['username' => 'gellert']);

        $this->post(route('login.store'), ['username' => 'Gellert', 'password' => 'Titkos-jelszo-123']);
        $this->assertAuthenticated();
        $this->post(route('logout'));
        $this->post(route('login.store'), ['username' => 'gellert', 'password' => 'Titkos-jelszo-123']);
        $this->assertAuthenticated();
    }

    public function test_command_rejects_case_variant_duplicate(): void
    {
        User::factory()->create(['username' => 'gellert']);

        $this->artisan('app:create-admin', [
            '--name' => 'Másik',
            '--username' => 'GELLERT',
            '--password' => 'Titkos-jelszo-123',
        ])->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }
}
