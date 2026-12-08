<?php

namespace App\Modules\Platform\Api\Http\Middleware;

use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Platform\Api\Models\DeviceToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * S16.1 Signs the request in with the phone's bearer token and applies the website's account checks:
 * a verified mobile number, guardian consent for under-18s, and no suspended accounts.
 */
class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) $request->bearerToken();
        $token = $plain === '' ? null : DeviceToken::findLive($plain);
        if ($token === null) {
            return response()->json(['message' => 'Please sign in again.', 'reason' => 'signed_out'], 401);
        }
        $user = $token->user;
        $reason = match (true) {
            $user->status === AccountStatus::Suspended => ['This account is suspended. Please contact support.', 'suspended'],
            $user->mobile_verified_at === null => ['Verify your mobile number on the website first.', 'mobile_unverified'],
            $user->status === AccountStatus::PendingGuardian => ['We are waiting for your parent or guardian to agree.', 'guardian_pending'],
            default => null,
        };
        if ($reason !== null) {
            return response()->json(['message' => $reason[0], 'reason' => $reason[1]], 403);
        }
        // Record use at most every five minutes, so reads do not write on every request.
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now(), 'last_ip' => $request->ip(), 'app_version' => $request->header('X-App-Version') ?? $token->app_version])->save();
        }
        Auth::setUser($user);
        $request->attributes->set('device', $token);

        return $next($request);
    }
}
