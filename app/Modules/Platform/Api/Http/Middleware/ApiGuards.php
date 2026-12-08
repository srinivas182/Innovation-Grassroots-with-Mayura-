<?php

namespace App\Modules\Platform\Api\Http\Middleware;

use App\Modules\Platform\Api\AppVersion;
use App\Modules\Platform\Operations\ModuleSwitches;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * S16.1 Every API request: apps older than the minimum version are asked to update (426), and
 * endpoints of a module staff switched off answer 404 with the module's name.
 */
class ApiGuards
{
    public function handle(Request $request, Closure $next): Response
    {
        $version = $request->header('X-App-Version');
        if (is_string($version) && $version !== '' && ! AppVersion::supported($version)) {
            return response()->json(['message' => 'Please update the app to keep using it.', 'reason' => 'update_required', 'minimumVersion' => config('mobile.minimum_version')], 426);
        }
        $off = ModuleSwitches::offFor($request->route()?->getName());
        if ($off !== null) {
            return response()->json(['message' => ModuleSwitches::MODULES[$off]['label'].' is switched off for now.', 'reason' => 'module_off', 'module' => $off], 404);
        }

        return $next($request);
    }
}
