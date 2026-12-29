<?php

namespace App\Providers;

use App\Models\Account;
use App\Models\Transaction;
use App\Rates\ExchangeRates;
use App\Rates\MnbExchangeRates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ExchangeRates::class, MnbExchangeRates::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->bindPublicIds();
    }

    /**
     * Resolved through the visibility scope, so a member gets the same 404 for a row she may not see as for a missing one.
     * Lives here and not in routes/: route:cache skips the route files, and the binders would silently vanish.
     */
    protected function bindPublicIds(): void
    {
        Route::bind('transaction', fn (string $id) => Transaction::query()->visibleTo(request()->user())->where('public_id', $id)->firstOrFail());
        Route::bind('account', fn (string $id) => Account::query()->visibleTo(request()->user())->where('public_id', $id)->firstOrFail());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
