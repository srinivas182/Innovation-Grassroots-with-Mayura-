<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Retest 28 Dec: every action a person takes from a page gets a short confirmation ("Saved." or "Removed."),
 * shown at the top right. Actions that already say something, that failed, or that are background
 * housekeeping (reading notifications, drafts, signing in and out) stay as they are.
 */
class ConfirmActions
{
    /** Route names (wildcards allowed) that never get the generic message. */
    private const QUIET = ['login', 'logout', 'register*', 'password.*', 'verification.*', 'two-factor*', 'identity.email-code.*',
        '*.read', '*.read-all', 'welcome.seen', '*.draft', '*.draft.*', '*.suggest', '*.prompt', '*.briefing', '*.track', 'api.*', 'appearance*',
        // S57 a quiz shows its own result, and a lesson moves on to the next one.
        'learning.lessons.complete'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') || ! $request->header('X-Inertia') || ! $response instanceof RedirectResponse || ! $request->hasSession()) {
            return $response;
        }
        $session = $request->session();
        // Only what this request flashed counts; the previous page's message is still readable until it ends.
        $flashed = (array) $session->get('_flash.new', []);
        if (in_array('status', $flashed, true) || in_array('errors', $flashed, true) || $request->routeIs(...self::QUIET)) {
            return $response;
        }
        $session->flash('status', $request->isMethod('DELETE') ? 'Removed.' : 'Saved.');

        return $response;
    }
}
