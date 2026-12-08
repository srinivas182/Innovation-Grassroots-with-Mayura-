<?php

namespace App\Http\Middleware;

use App\Modules\Platform\Operations\ModuleSwitches;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** S7-A2 Pages of a switched-off module show a short notice instead (status 404 for search engines). */
class EnforceModuleSwitches
{
    public function handle(Request $request, Closure $next): Response
    {
        $off = ModuleSwitches::offFor($request->route()?->getName());
        if ($off === null) {
            return $next($request);
        }
        if (! $request->isMethod('GET')) {
            abort(404);
        }

        return Inertia::render('module-off', ['module' => ModuleSwitches::MODULES[$off]['label']])->toResponse($request)->setStatusCode(404);
    }
}
