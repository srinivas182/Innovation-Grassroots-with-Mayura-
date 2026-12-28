<?php

use App\Http\Middleware\ConfirmActions;
use App\Http\Middleware\EnforceModuleSwitches;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordActivityDay;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\Identity\Http\Middleware\EnsureAccountReady;
use App\Modules\Identity\Http\Middleware\RestrictModeratorAreas;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
            ConfirmActions::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnforceModuleSwitches::class,
            RecordActivityDay::class,
            SecurityHeaders::class,
            RestrictModeratorAreas::class,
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
        $middleware->validateCsrfTokens(except: ['payments/*/notify', 'webhooks/whatsapp', 'webhooks/sms', 'webhooks/escrow/*', 'webhooks/huru/*']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // S16.1 The mobile API always answers in JSON.
        $exceptions->shouldRenderJsonWhen(fn ($request): bool => $request->is('api/*') || $request->expectsJson());
        // S11.3 Errors go to Sentry once SENTRY_LARAVEL_DSN is set (see config/sentry.php for the scrubbing).
        if (class_exists(Integration::class)) {
            Integration::handles($exceptions);
        }
        // QA GE-035 Branded error pages with a way back, instead of the framework's bare "403 | This action is unauthorized".
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request): SymfonyResponse {
            $status = $response->getStatusCode();
            $branded = [403, 404, 419, 429, 500, 503];
            if ($request->is('api/*') || $request->expectsJson() || ! in_array($status, $branded, true)
                || ($status >= 500 && config('app.debug'))) {
                return $response;
            }

            $message = $e instanceof HttpExceptionInterface && $status < 500 && $e->getMessage() !== '' && strlen($e->getMessage()) <= 200
                && $e->getMessage() !== 'This action is unauthorized.' ? $e->getMessage() : null;

            return Inertia::render('error', ['status' => $status, 'message' => $message])->toResponse($request)->setStatusCode($status);
        });
    })->create();
