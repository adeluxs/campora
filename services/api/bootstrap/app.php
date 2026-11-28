<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\TouchLastSeen;
use App\Http\Middleware\UseSanctumGuard;
use App\Support\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Nginx and the Next.js server run on the same host; trust them so rate limits and audit logs see the
        // real client IP from X-Forwarded-For instead of 127.0.0.1 for every user.
        $middleware->trustProxies(at: array_filter(explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))));
        $middleware->alias([
            'permission' => RequirePermission::class,
            'active' => EnsureAccountActive::class,
        ]);
        $middleware->api(prepend: [
            UseSanctumGuard::class,
        ], append: [
            TouchLastSeen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Reports unhandled exceptions to Sentry when SENTRY_LARAVEL_DSN is set; no-op otherwise.
        Integration::handles($exceptions);
        ApiExceptionRenderer::register($exceptions);
    })->create();
