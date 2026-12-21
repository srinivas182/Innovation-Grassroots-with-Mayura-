<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Identity\Support\TrustCheck;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in people must verify their mobile number first; under-18s wait for
 * guardian consent; suspended accounts are stopped; everyone gives POPIA permission (S24).
 */
class EnsureAccountReady
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        // S26 Part A Every role confirms both the phone and the email address.
        if ($user->mobile_verified_at === null || $user->email_verified_at === null) {
            return redirect()->route('identity.mobile.show');
        }

        if ($user->status === AccountStatus::PendingGuardian) {
            return redirect()->route('identity.guardian.pending');
        }

        if ($user->status === AccountStatus::Suspended) {
            abort(403, 'This account is suspended. Please contact support.');
        }

        // S24 POPIA: permission to hold their personal information, asked once per version of the statement.
        if (DataConsent::needed($user)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, 'Please give permission to hold your personal information first.');
            }

            return redirect()->route('identity.data-consent.show');
        }

        // S26 Part B Verified member: until HQ approves, the person reaches only the check itself, Help and Settings.
        if (TrustCheck::blocks($user) && ! $this->openWhileChecking($request)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, 'Finish your verification first.');
            }

            return redirect()->route('identity.trust.show');
        }

        return $next($request);
    }

    private function openWhileChecking(Request $request): bool
    {
        $path = ltrim($request->path(), '/');
        foreach (TrustCheck::OPEN_PATHS as $open) {
            if ($path === rtrim($open, '/') || str_starts_with($path, rtrim($open, '/').'/') || (str_ends_with($open, '/') && str_starts_with($path, $open))) {
                return true;
            }
        }

        return false;
    }
}
