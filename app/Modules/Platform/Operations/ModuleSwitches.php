<?php

namespace App\Modules\Platform\Operations;

use App\Modules\Ecosystem\Support\SiteSettings;
use Illuminate\Database\QueryException;

/**
 * S7-A2 Module switches. A switched-off module is hidden from navigation and its pages
 * (matched by route name) show a short "switched off" page instead.
 */
final class ModuleSwitches
{
    /** @var array<string, array{label: string, routes: list<string>}> More specific prefixes first. */
    public const MODULES = [
        'jobs' => ['label' => 'Jobs and learnerships', 'routes' => ['mentorship.jobs.']],
        'cofounders' => ['label' => 'Co-founder matching', 'routes' => ['mentorship.cofounders.']],
        'challenges' => ['label' => 'Challenges', 'routes' => ['ecosystem.challenges.', 'ecosystem.judging.']],
        'pilots' => ['label' => 'Pilots', 'routes' => ['ecosystem.pilots.']],
        'providers' => ['label' => 'Service providers', 'routes' => ['ecosystem.providers.', 'ecosystem.quotes.', 'ecosystem.provider.']],
        'events' => ['label' => 'Events and demo days', 'routes' => ['ecosystem.events.']],
        'learning' => ['label' => 'Learning', 'routes' => ['learning.', 'api.learning.']],
        'mentorship' => ['label' => 'Mentorship', 'routes' => ['mentorship.', 'api.mentorship.']],
        'investing' => ['label' => 'Investing', 'routes' => ['investing.', 'api.investing.']],
        'whatsapp_bot' => ['label' => 'WhatsApp learning bot', 'routes' => []],
        'idea_bank' => ['label' => 'Idea Bank', 'routes' => ['ventures.ideas.', 'ventures.idea-bank.', 'ventures.idea-offers.']],
    ];

    /** Routes that stay on whatever the switches say: staff pages and payments for what people already bought. */
    public const ALWAYS_ON = ['investing.admin.', 'mentorship.admin.', 'learning.admin.', 'ecosystem.providers.admin', 'ecosystem.providers.verify'];

    /** @return array<string, bool> */
    public static function all(): array
    {
        try {
            $stored = SiteSettings::get('modules');
        } catch (QueryException) {
            $stored = []; // No database yet (first install): everything on.
        }
        $out = [];
        foreach (array_keys(self::MODULES) as $key) {
            $out[$key] = (bool) ($stored[$key] ?? true);
        }

        return $out;
    }

    public static function enabled(string $module): bool
    {
        return self::all()[$module] ?? true;
    }

    /** The module a route belongs to, if it is switched off. */
    public static function offFor(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }
        foreach (self::ALWAYS_ON as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return null;
            }
        }
        $all = self::all();
        foreach (self::MODULES as $key => $module) {
            foreach ($module['routes'] as $prefix) {
                if (str_starts_with($routeName, $prefix)) {
                    return $all[$key] ? null : $key;
                }
            }
        }

        return null;
    }
}
