<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** S8-A2 Notes once a day that a signed-in person used the platform, for weekly-active counts. */
class RecordActivityDay
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null) {
            $day = now('Africa/Johannesburg')->toDateString();
            Cache::remember('active:'.$user->id.':'.$day, 86400, function () use ($user, $day): bool {
                DB::table('user_activity_days')->insertOrIgnore(['user_id' => $user->id, 'day' => $day]);

                return true;
            });
        }

        return $next($request);
    }
}
