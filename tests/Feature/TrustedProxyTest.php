<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_forwarded_https_host_generates_https_urls(): void
    {
        $this->get('/', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'abc.trycloudflare.com', 'X-Forwarded-Port' => '443'])
            ->assertRedirect('https://abc.trycloudflare.com/login');
    }

    public function test_untrusted_remote_addr_ignores_forwarded_headers(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->get('/', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'abc.trycloudflare.com', 'X-Forwarded-Port' => '443'])
            ->assertRedirectContains('http://localhost');
    }

    public function test_spoofed_forwarded_for_cannot_bypass_login_throttle(): void
    {
        $errors = [];

        foreach (range(1, 6) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
                ->from('/login')
                ->post('/login', ['username' => 'nobody', 'password' => 'wrong'], [
                    'X-Forwarded-For' => "203.0.113.{$i}, 198.51.100.7",
                ])
                ->assertRedirect('/login')
                ->assertSessionHasErrors('username');

            $errors[] = session('errors')->first('username');
        }

        // A new client address on every attempt, yet the sixth one is throttled: the key ignores the spoofed hop.
        $this->assertSame(array_fill(0, 5, __('auth.failed')), array_slice($errors, 0, 5));
        $this->assertStringStartsWith('Túl sok belépési kísérlet.', $errors[5]);
    }
}
