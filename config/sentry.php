<?php

use App\Modules\Platform\Launch\SentryScrubber;

/*
 * S11.3 Error tracking. Off until SENTRY_LARAVEL_DSN is set. Personal information is never sent:
 * send_default_pii is off and every event passes through SentryScrubber first.
 */
return [
    'dsn' => env('SENTRY_LARAVEL_DSN'),
    'release' => env('SENTRY_RELEASE'),
    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV')),
    'sample_rate' => (float) env('SENTRY_SAMPLE_RATE', 1.0),
    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null ? null : (float) env('SENTRY_TRACES_SAMPLE_RATE'),
    'send_default_pii' => false,
    'before_send' => [SentryScrubber::class, 'scrub'],
    'breadcrumbs' => [
        'logs' => true,
        'cache' => false,
        'sql_queries' => true,
        // Query values can hold names and numbers, so only the SQL itself is kept.
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        'http_client_requests' => true,
    ],
    'tracing' => [
        'sql_queries' => true,
        'sql_bindings' => false,
    ],
];
