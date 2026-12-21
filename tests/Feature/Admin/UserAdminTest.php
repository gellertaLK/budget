<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserAdminTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Jelszo-12345';

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_index_lists_all_users_sorted_by_name(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Zoli']);
        User::factory()->create(['name' => 'Anna', 'is_active' => false]);

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users', 2)
                ->where('users.0.name', 'Anna')
                ->where('users.0.isActive', false)
                ->where('users.1.isAdmin', true)
                ->missing('users.0.password'));
    }

    public function test_admin_creates_user_who_can_log_in(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), [
            'name' => 'Peti',
            'username' => 'Peti',
            'password' => self::PASSWORD,
            'is_admin' => 1,
        ])->assertRedirect(route('admin.users.index'));

        $user = User::where('username', 'peti')->firstOrFail();
        $this->assertFalse($user->is_admin);
        $this->assertTrue($user->is_active);

        auth()->logout();
        $this->post('/login', ['username' => 'Peti', 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_update_without_password_keeps_old_one(): void
    {
        $user = User::factory()->create(['username' => 'anna', 'password' => self::PASSWORD]);
        $old = $user->password;

        $this->actingAs($this->admin())->put(route('admin.users.update', $user), [
            'name' => 'Uj Nev',
            'username' => $user->username,
            'password' => '',
        ])->assertRedirect(route('admin.users.index'));

        $user->refresh();
        $this->assertSame('Uj Nev', $user->name);
        $this->assertSame($old, $user->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
    }

    public function test_update_with_password_changes_it(): void
    {
        $user = User::factory()->create(['username' => 'anna', 'password' => self::PASSWORD]);

        $this->actingAs($this->admin())->put(route('admin.users.update', $user), [
            'name' => $user->name,
            'username' => $user->username,
            'password' => 'Masik-jelszo-1',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue(Hash::check('Masik-jelszo-1', $user->fresh()->password));
    }

    public function test_deactivate_blocks_login_and_activate_restores(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['username' => 'anna', 'password' => self::PASSWORD]);

        $this->actingAs($admin)->patch(route('admin.users.deactivate', $user))->assertRedirect();
        $this->assertFalse($user->fresh()->is_active);

        auth()->logout();
        $this->post('/login', ['username' => $user->username, 'password' => self::PASSWORD]);
        $this->assertGuest();

        $this->actingAs($admin)->patch(route('admin.users.activate', $user))->assertRedirect();
        $this->assertTrue($user->fresh()->is_active);

        auth()->logout();
        $this->post('/login', ['username' => $user->username, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.users.deactivate', $admin))
            ->assertRedirect()
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Saját magadat nem tilthatod le.']);

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_username_unique_and_alpha_dash(): void
    {
        $admin = $this->admin();
        User::factory()->create(['username' => 'peti']);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'X', 'username' => 'peti', 'password' => self::PASSWORD,
        ])->assertSessionHasErrors('username');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'X', 'username' => 'PETI', 'password' => self::PASSWORD,
        ])->assertSessionHasErrors('username');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'X', 'username' => 'bad name!', 'password' => self::PASSWORD,
        ])->assertSessionHasErrors('username');

        $this->assertSame(2, User::count());
    }

    public function test_user_can_keep_own_username_on_update(): void
    {
        $user = User::factory()->create(['username' => 'peti']);

        $this->actingAs($this->admin())->put(route('admin.users.update', $user), [
            'name' => 'Peti', 'username' => 'PETI',
        ])->assertSessionHasNoErrors();
    }

    public function test_password_required_on_create(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), [
            'name' => 'X', 'username' => 'xx',
        ])->assertSessionHasErrors('password');
    }

    public function test_non_admin_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($user)->patch(route('admin.users.deactivate', $user))->assertForbidden();
    }
}
