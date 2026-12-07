<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in people must verify their mobile number first; under-18s wait for
 * guardian consent; suspended accounts are stopped.
 */
class EnsureAccountReady
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->mobile_verified_at === null) {
            return redirect()->route('identity.mobile.show');
        }

        if ($user->status === AccountStatus::PendingGuardian) {
            return redirect()->route('identity.guardian.pending');
        }

        if ($user->status === AccountStatus::Suspended) {
            abort(403, 'This account is suspended. Please contact support.');
        }

        return $next($request);
    }
}
