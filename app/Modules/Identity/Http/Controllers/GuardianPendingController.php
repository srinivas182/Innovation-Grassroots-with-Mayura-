<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Holding page for under-18s until a parent or guardian consents (consent flow: S2-A2). */
class GuardianPendingController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->status !== AccountStatus::PendingGuardian) {
            return to_route('dashboard');
        }

        return Inertia::render('identity/pending-guardian');
    }
}
