<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Http\Controllers\TwoStepChallengeController;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\TwoStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, SendOneTimeCode $sendCode): RedirectResponse
    {
        $request->authenticate();

        /** @var User $user */
        $user = $request->user();

        // Two-step login: sign out again and ask for a code sent to the verified mobile number.
        if (TwoStep::appliesTo($user)) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put(TwoStepChallengeController::SESSION_KEY, $user->id);
            $request->session()->put('two_step.remember', $request->boolean('remember'));

            $sendCode->handle($user, OneTimeCode::LOGIN);

            return to_route('identity.two-step.show');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
