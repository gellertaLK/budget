<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserUsernameTest extends TestCase
{
    use RefreshDatabase;

    public function test_username_is_trimmed_and_lowercased(): void
    {
        $user = User::factory()->create(['username' => ' MiXed ']);

        $this->assertSame('mixed', $user->username);
        $this->assertDatabaseHas('users', ['username' => 'mixed']);
    }
}
