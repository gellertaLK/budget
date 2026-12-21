<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();

        $this->app->booted(fn () => $this->removePasswordConfirmationRoutes());
    }

    /**
     * Fortify registers its password confirmation routes unconditionally, but the app has no such
     * flow (spec 7.1) and the page answered 500. Once every route is registered, rebuild the route
     * collection without them; the other Fortify routes stay as Fortify registered them.
     */
    private function removePasswordConfirmationRoutes(): void
    {
        $dropped = ['password.confirm', 'password.confirm.store', 'password.confirmation'];
        $router = $this->app->make(Router::class);
        $kept = new RouteCollection;

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (! in_array($route->getName(), $dropped, true)) {
                $kept->add($route);
            }
        }

        $router->setRoutes($kept);
    }

    /**
     * Authenticate by case-insensitive username; only active users may log in.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::where('username', Str::lower((string) $request->input(Fortify::username())))->first();

            if ($user && $user->is_active && Hash::check((string) $request->input('password'), $user->password)) {
                return $user;
            }

            return null;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            // The limiter runs before validation, so a non-string username (e.g. username[]=x) must not crash it.
            $username = $request->input(Fortify::username());
            $username = is_string($username) ? $username : '';

            $throttleKey = Str::transliterate(Str::lower($username).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
