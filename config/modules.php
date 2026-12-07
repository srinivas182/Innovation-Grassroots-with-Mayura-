<?php

use App\Modules\Ecosystem\EcosystemServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Investing\InvestingServiceProvider;
use App\Modules\Learning\LearningServiceProvider;
use App\Modules\Mentorship\MentorshipServiceProvider;
use App\Modules\Platform\PlatformServiceProvider;
use App\Modules\Ventures\VenturesServiceProvider;

/*
| Domain modules. Each module lives in app/Modules/<Name> and is owned by one team.
| "enabled" switches the module's feature flag on by default; unfinished modules
| stay hidden until they are ready.
*/

return [
    'identity' => [
        'provider' => IdentityServiceProvider::class,
        'team' => 'A',
        'enabled' => (bool) env('MODULE_IDENTITY_ENABLED', false),
    ],
    'platform' => [
        'provider' => PlatformServiceProvider::class,
        'team' => 'A',
        'enabled' => (bool) env('MODULE_PLATFORM_ENABLED', false),
    ],
    'learning' => [
        'provider' => LearningServiceProvider::class,
        'team' => 'B',
        'enabled' => (bool) env('MODULE_LEARNING_ENABLED', false),
    ],
    'mentorship' => [
        'provider' => MentorshipServiceProvider::class,
        'team' => 'B',
        'enabled' => (bool) env('MODULE_MENTORSHIP_ENABLED', false),
    ],
    'ventures' => [
        'provider' => VenturesServiceProvider::class,
        'team' => 'C',
        'enabled' => (bool) env('MODULE_VENTURES_ENABLED', false),
    ],
    'investing' => [
        'provider' => InvestingServiceProvider::class,
        'team' => 'C',
        'enabled' => (bool) env('MODULE_INVESTING_ENABLED', false),
    ],
    'ecosystem' => [
        'provider' => EcosystemServiceProvider::class,
        'team' => 'D',
        'enabled' => (bool) env('MODULE_ECOSYSTEM_ENABLED', false),
    ],
];
