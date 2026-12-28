<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Behind the Cloudflare quick tunnel (phone mode) URLs must follow the forwarded https host.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->web(append: [
            EnsureUserIsActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias(['admin' => EnsureUserIsAdmin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A QueryException message carries the SQL with its bindings (IBANs, names, amounts). Log the SQLSTATE and
        // the first application frame only, and skip the default report.
        $exceptions->report(function (QueryException $e): void {
            $frame = collect($e->getTrace())->first(fn (array $f): bool => isset($f['file']) && ! str_contains($f['file'], '/vendor/'));

            Log::error('Database query failed.', [
                'sqlstate' => $e->errorInfo[0] ?? null,
                'at' => isset($frame['file']) ? basename($frame['file']).':'.($frame['line'] ?? 0) : null,
            ]);
        })->stop();

        // Inertia shows a non-Inertia error response as an English modal. Answer the two errors a
        // family member can run into with a redirect back and a Hungarian message instead.
        // 303 because the CSRF and throttle middleware run outside HandleInertiaRequests.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->expectsJson()) {
                return $response;
            }

            // Expired session or stale tab: the page the redirect lands on carries a fresh XSRF-TOKEN cookie.
            if ($response->getStatusCode() === 419) {
                Inertia::flash('toast', ['type' => 'warning', 'message' => 'A munkamenet lejárt, próbáld újra.']);

                return back(303);
            }

            if ($response->getStatusCode() === 429 && $request->routeIs('login.store')) {
                $seconds = max(1, (int) $response->headers->get('Retry-After', '60'));

                return back(303)->withErrors([
                    'username' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
                ]);
            }

            return $response;
        });
    })->create();
