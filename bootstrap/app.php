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

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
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

        // Payment gateways post notifications without a CSRF token; each one is verified by its driver.
        $middleware->validateCsrfTokens(except: ['payments/*/notify', 'webhooks/whatsapp', 'webhooks/sms']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
