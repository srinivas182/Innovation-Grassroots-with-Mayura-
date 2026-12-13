<?php

use App\Http\Middleware\EnforceModuleSwitches;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordActivityDay;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\Identity\Http\Middleware\EnsureAccountReady;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnforceModuleSwitches::class,
            RecordActivityDay::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'account.ready' => EnsureAccountReady::class,
        ]);

        // Behind Cloudflare: trust the proxy that passes the visitor's address on (comma-separated ranges, or *).
        // Docker sets TRUSTED_PROXIES as a real environment variable, so it is read here even with cached config.
        $proxies = (string) env('TRUSTED_PROXIES', '');
        if ($proxies !== '') {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Payment gateways post notifications without a CSRF token; each one is verified by its driver.
        $middleware->validateCsrfTokens(except: ['payments/*/notify', 'webhooks/whatsapp', 'webhooks/sms', 'webhooks/escrow/*']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // S16.1 The mobile API always answers in JSON.
        $exceptions->shouldRenderJsonWhen(fn ($request): bool => $request->is('api/*') || $request->expectsJson());
        // S11.3 Errors go to Sentry once SENTRY_LARAVEL_DSN is set (see config/sentry.php for the scrubbing).
        if (class_exists(Integration::class)) {
            Integration::handles($exceptions);
        }
    })->create();
