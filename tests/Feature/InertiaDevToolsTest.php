<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\DevTools\DevTools;
use Inertia\DevTools\DevToolsServiceProvider;
use Tests\TestCase;

class InertiaDevToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_devtools_is_off_by_default_even_in_local_environment(): void
    {
        $this->app['env'] = 'local';

        $this->assertFalse(config('inertia.devtools.enabled'));
        $this->assertFalse(DevTools::enabled());
    }

    public function test_guest_cannot_read_devtools_entries_in_local_environment(): void
    {
        // Boot the devtools provider again as a local app would, so its routes would register if enabled.
        $this->app['env'] = 'local';
        $this->app->register(DevToolsServiceProvider::class, force: true);

        $response = $this->get('/_inertia/devtools/entries');

        $response->assertNotFound();
        $this->assertStringNotContainsString('"props"', (string) $response->getContent());
    }
}
