<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\SendEmailCode;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Actions\VerifyOneTimeCode;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MobileVerificationController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->mobile_verified_at !== null && $user->email_verified_at !== null) {
            return $this->next($user, welcome: false);
        }

        // S26 Part A Every role confirms both the phone and the email address, on one screen.
        return Inertia::render('identity/verify-mobile', [
            'maskedMobile' => $user->mobile !== null ? MobileNumber::mask($user->mobile) : null,
            'channel' => $user->preferred_channel,
            'status' => $request->session()->get('status'),
            'mobileDone' => $user->mobile_verified_at !== null,
            'emailDone' => $user->email_verified_at !== null,
            'maskedEmail' => self::maskEmail((string) $user->email),
        ]);
    }

    public function send(Request $request, SendOneTimeCode $send): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(['whatsapp', 'sms'])]]);

        /** @var User $user */
        $user = $request->user();
        $send->handle($user, OneTimeCode::VERIFY_MOBILE, $data['channel']);

        return back()->with('status', 'code-sent');
    }

    public function verify(Request $request, VerifyOneTimeCode $verify): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        /** @var User $user */
        $user = $request->user();
        $verify->handle($user, OneTimeCode::VERIFY_MOBILE, $data['code']);

        $user->forceFill(['mobile_verified_at' => now()])->save();
        app(RecordAuditEvent::class)->handle('user.mobile_verified', $user);

        return $user->email_verified_at === null ? to_route('identity.mobile.show')->with('status', 'mobile-verified') : $this->next($user);
    }

    public function sendEmail(Request $request, SendEmailCode $send): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $send->handle($user);

        return back()->with('status', 'email-code-sent');
    }

    public function verifyEmail(Request $request, VerifyOneTimeCode $verify): RedirectResponse
    {
        $data = $request->validate(['email_code' => ['required', 'digits:6']], ['email_code.digits' => 'Enter the six-digit code from the email.']);
        /** @var User $user */
        $user = $request->user();
        try {
            $verify->handle($user, OneTimeCode::VERIFY_EMAIL, $data['email_code']);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['email_code' => $e->errors()['code'] ?? ['That code is not right.']]);
        }
        $user->forceFill(['email_verified_at' => now()])->save();
        app(RecordAuditEvent::class)->handle('user.email_verified', $user);

        return $user->mobile_verified_at === null ? to_route('identity.mobile.show')->with('status', 'email-verified') : $this->next($user);
    }

    /** Where someone goes once both the phone and the email are confirmed. */
    private function next(User $user, bool $welcome = true): RedirectResponse
    {
        // S29 The first page after sign-up says thank you and what comes next (welcome banner).
        if ($welcome) {
            session()->flash('status', 'welcome');
        }

        // S25 Part C A new student or innovator goes straight to the mentors who match their idea.
        if ($user->hasRole('student') && $user->profile?->idea_summary !== null && $user->status !== AccountStatus::PendingGuardian) {
            return to_route('mentorship.for-you');
        }

        // S26 Part B Every other role goes to the Verified member check first.
        if (TrustCheck::blocks($user)) {
            return to_route('identity.trust.show');
        }

        // S25 Part D A new mentor goes straight to the short application, so HQ can vet them.
        if ($user->hasRole('mentor') && $user->active_role === 'mentor' && ! MentorApplication::where('user_id', $user->id)->exists()) {
            return to_route('mentorship.apply');
        }

        return to_route('dashboard');
    }

    private static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 2).str_repeat('*', max(1, mb_strlen($name) - 2)).'@'.$domain;
    }
}
