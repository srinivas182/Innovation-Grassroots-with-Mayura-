<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * QA GE-013 Moderators look after trust, safety and checks: cases, moderation, identity, milestone evidence, partner
 * applications, the funding directory and goals. Money set-up and payouts, platform set-up, people administration and
 * launch tools are for administrators only, enforced here for every route in those areas (not only hidden in the menu).
 */
class RestrictModeratorAreas
{
    /** Path prefixes only administrators may open. */
    public const ADMIN_ONLY = [
        'admin/escrow', 'admin/ambassador-payouts', 'admin/ambassador-sponsors', 'admin/exits', 'admin/uat', 'admin/pilot',
        'admin/funding-report', 'admin/diaspora', 'admin/billing', 'admin/partners', 'admin/integrations',
        'admin/users', 'admin/messaging', 'admin/modules', 'admin/launch',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $user->hasRole('admin') && $user->hasRole('moderator') && self::restricted($request->path())) {
            abort(403, 'This area is for administrators.');
        }

        return $next($request);
    }

    public static function restricted(string $path): bool
    {
        foreach (self::ADMIN_ONLY as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/') || str_starts_with($path, $prefix.'.')) {
                return true;
            }
        }

        return false;
    }
}
