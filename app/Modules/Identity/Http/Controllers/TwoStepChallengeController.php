<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Actions\VerifyOneTimeCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\MobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Second step of login: a code sent to the person's verified mobile number. */
class TwoStepChallengeController extends Controller
{
    public const SESSION_KEY = 'two_step.user_id';

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return to_route('login');
        }

        return Inertia::render('identity/two-step', [
            'maskedMobile' => MobileNumber::mask((string) $user->mobile),
            'channel' => $user->preferred_channel,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function resend(Request $request, SendOneTimeCode $send): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return to_route('login');
        }

        // S20 The person may ask for the other channel (WhatsApp or SMS) instead.
        $channel = $request->validate(['channel' => ['nullable', 'in:whatsapp,sms']])['channel'] ?? null;
        $send->handle($user, OneTimeCode::LOGIN, $channel);

        return back()->with('status', 'code-sent');
    }

    public function verify(Request $request, VerifyOneTimeCode $verify): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return to_route('login');
        }

        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $verify->handle($user, OneTimeCode::LOGIN, $data['code']);

        $remember = (bool) $request->session()->pull('two_step.remember', false);
        $request->session()->forget(self::SESSION_KEY);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get(self::SESSION_KEY);

        return is_int($id) ? User::find($id) : null;
    }
}
