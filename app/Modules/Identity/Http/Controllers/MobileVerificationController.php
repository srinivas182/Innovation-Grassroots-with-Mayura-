<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Actions\VerifyOneTimeCode;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MobileVerificationController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->mobile_verified_at !== null) {
            return to_route('dashboard');
        }

        return Inertia::render('identity/verify-mobile', [
            'maskedMobile' => $user->mobile !== null ? MobileNumber::mask($user->mobile) : null,
            'channel' => $user->preferred_channel,
            'status' => $request->session()->get('status'),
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

        // S25 Part C A new student or innovator goes straight to the mentors who match their idea.
        if ($user->hasRole('student') && $user->profile?->idea_summary !== null && $user->status !== AccountStatus::PendingGuardian) {
            return to_route('mentorship.for-you');
        }

        // S25 Part D A new mentor goes straight to the short application, so HQ can vet them.
        if ($user->hasRole('mentor') && $user->active_role === 'mentor' && ! MentorApplication::where('user_id', $user->id)->exists()) {
            return to_route('mentorship.apply');
        }

        return to_route('dashboard');
    }
}
