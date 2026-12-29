<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RouteBindingTest extends TestCase
{
    public function test_route_files_register_no_bindings(): void
    {
        foreach (File::allFiles(base_path('routes')) as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/Route::(bind|model|pattern)\(/',
                $file->getContents(),
                "{$file->getRelativePathname()} registers a route binding; route:cache skips route files, so bind in AppServiceProvider::boot().",
            );
        }
    }
}
