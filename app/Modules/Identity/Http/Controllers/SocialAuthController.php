<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Identity\Support\SocialProviders;
use App\Modules\Identity\Support\TwoStep;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as TwoUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * S20 Sign in with Google or Facebook, and link either to an existing account.
 *
 * - A linked account signs straight in (with the two-step code when the person's roles need it).
 * - An email that already has an account is never linked automatically: the person signs in with their password first and
 *   links from Settings -> Security, so nobody can take over an account through a social profile with the same email.
 * - A new email goes to sign-up with the name and email filled in; the account is linked once sign-up completes.
 */
class SocialAuthController extends Controller
{
    public const PENDING = 'social.pending';

    public function redirect(string $provider): SymfonyRedirect|RedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        $driver = Socialite::driver($provider);

        // Facebook shares the email only when asked; Google includes it by default.
        if ($driver instanceof AbstractProvider) {
            $driver->scopes($provider === 'facebook' ? ['email'] : []);
        }

        return $driver->redirect();
    }

    public function callback(Request $request, string $provider, SendOneTimeCode $sendCode): RedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);
        $label = SocialProviders::ALL[$provider];

        try {
            $social = Socialite::driver($provider)->user();
        } catch (Throwable) {
            return $this->failed($request, "We couldn't sign you in with {$label}. Please try again.");
        }

        $id = (string) $social->getId();
        if ($id === '') {
            return $this->failed($request, "{$label} didn't share your account details. Please try again.");
        }

        $linked = SocialAccount::where('provider', $provider)->where('provider_id', $id)->first();

        // Signed in already: link this provider to the current account.
        if ($request->user() !== null) {
            return $this->link($request->user(), $provider, $id, $social, $linked);
        }

        if ($linked !== null) {
            $linked->update(['last_used_at' => now()]);

            return $this->signIn($request, $linked->user, $sendCode);
        }

        $email = strtolower((string) $social->getEmail());
        if ($email !== '' && User::where('email', $email)->exists()) {
            return to_route('login')->with('status', "An account with this email already exists. Log in with your password, then connect {$label} in Settings → Security.");
        }

        $request->session()->put(self::PENDING, [
            'provider' => $provider,
            'provider_id' => $id,
            'name' => (string) $social->getName(),
            'email' => $email,
            'email_verified' => $provider === 'google' && (bool) data_get($social instanceof TwoUser ? $social->getRaw() : [], 'email_verified', false),
        ]);

        return to_route('register')->with('status', "Almost there: finish creating your account and {$label} will be connected.");
    }

    public function unlink(Request $request, string $provider): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = $user->socialAccounts()->where('provider', $provider)->first();

        if ($account !== null) {
            $account->delete();
            app(RecordAuditEvent::class)->handle('user.social_unlinked', $user, ['provider' => $provider], []);
        }

        return back()->with('status', 'social-unlinked');
    }

    /**
     * Called after sign-up: links the provider remembered from the sign-in attempt when the email matches.
     */
    public static function linkPending(Request $request, User $user): void
    {
        /** @var array{provider: string, provider_id: string, email: string, email_verified: bool}|null $pending */
        $pending = $request->session()->pull(self::PENDING);

        if ($pending === null || strtolower($user->email) !== $pending['email']) {
            return;
        }

        if (SocialAccount::where('provider', $pending['provider'])->where('provider_id', $pending['provider_id'])->exists()) {
            return;
        }

        SocialAccount::create(['user_id' => $user->id, 'provider' => $pending['provider'], 'provider_id' => $pending['provider_id'],
            'email' => $pending['email'], 'last_used_at' => now()]);

        if ($pending['email_verified'] && $user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        app(RecordAuditEvent::class)->handle('user.social_linked', $user, [], ['provider' => $pending['provider']]);
    }

    private function link(User $user, string $provider, string $id, SocialUser $social, ?SocialAccount $linked): RedirectResponse
    {
        $label = SocialProviders::ALL[$provider];

        if ($linked !== null && $linked->user_id !== $user->id) {
            return to_route('identity.settings.security')->withErrors(['social' => "That {$label} account is already connected to another person."]);
        }

        SocialAccount::updateOrCreate(['user_id' => $user->id, 'provider' => $provider],
            ['provider_id' => $id, 'email' => $social->getEmail(), 'last_used_at' => now()]);
        app(RecordAuditEvent::class)->handle('user.social_linked', $user, [], ['provider' => $provider]);

        return to_route('identity.settings.security')->with('status', 'social-linked');
    }

    private function signIn(Request $request, User $user, SendOneTimeCode $sendCode): RedirectResponse
    {
        // Same rule as a password login: roles that handle money or people still need the code on their phone.
        if (TwoStep::appliesTo($user)) {
            $request->session()->regenerate();
            $request->session()->put(TwoStepChallengeController::SESSION_KEY, $user->id);
            $request->session()->put('two_step.remember', true);
            $sendCode->handle($user, OneTimeCode::LOGIN);

            return to_route('identity.two-step.show');
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function failed(Request $request, string $message): RedirectResponse
    {
        return $request->user() !== null
            ? to_route('identity.settings.security')->withErrors(['social' => $message])
            : to_route('login')->withErrors(['email' => $message]);
    }
}
