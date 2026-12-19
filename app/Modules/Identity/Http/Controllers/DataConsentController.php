<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Support\DataConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** S24 POPIA permission to hold a person's personal information: asked on sign-in, withdrawn from settings. */
class DataConsentController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        if ($user->mobile_verified_at === null || $user->status === AccountStatus::PendingGuardian) {
            return redirect()->route('dashboard');
        }
        if (! DataConsent::needed($user)) {
            return redirect()->intended(route('dashboard'));
        }
        $open = DataConsent::openRequest($user);

        return Inertia::render('identity/data-consent', [
            'statement' => DataConsent::STATEMENT,
            'version' => DataConsent::VERSION,
            'renewal' => Consent::where('user_id', $user->id)->where('purpose', DataConsent::PURPOSE)->whereNotNull('granted_at')->whereNull('withdrawn_at')->exists(),
            'deletionRequestedOn' => $open?->created_at?->format('j M Y'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Tick the box to give permission, or ask us to close your account.']);
        DataConsent::grant($this->user($request), 'sign_in');

        return redirect()->intended(route('dashboard'))->with('status', 'data-consent-given');
    }

    /** Not agreeing (on the sign-in screen) or withdrawing (in settings): a POPIA deletion request for staff. */
    public function withdraw(Request $request): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['accepted'], 'reason' => ['nullable', 'string', 'max:1000']],
            ['confirm.accepted' => 'Tick the box to confirm you understand your account will be closed.']);
        $case = DataConsent::withdraw($this->user($request), $data['reason'] ?? null);

        return redirect()->route('identity.data-consent.show')->with('status', 'deletion-requested-'.$case->id);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
