<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\CodeGenerator;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Mentorship\Http\Controllers\GuardianOfferController;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Messaging\GuardedMessaging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Guardian pages, reached from the private link sent to the guardian (no account needed):
 * PG-01 consent request, PG-02 verify and consent, PG-03 guardian view, PG-04 manage consent.
 * Each visit is confirmed with a one-time code sent to the guardian's mobile.
 */
class GuardianController extends Controller
{
    private const VERIFIED_MINUTES = 30;

    public function show(Request $request, string $token): Response
    {
        $consent = $this->find($token);
        $verified = self::verifiedInSession($request, $consent);
        $minor = $consent->minor;

        return Inertia::render('guardian/show', [
            'token' => $token,
            'guardianName' => $consent->guardian_name,
            'learnerFirstName' => Str::before($minor->name, ' '),
            'status' => $consent->status,
            'maskedMobile' => MobileNumber::mask($consent->guardian_mobile),
            'verified' => $verified,
            'consentedAt' => $consent->consented_at?->toFormattedDateString(),
            // S19.2 mentoring terms that ask for shares or revenue wait for the guardian.
            'approvals' => $verified && $consent->status === GuardianConsent::CONSENTED ? GuardianOfferController::pending($minor->id) : [],
            // PG-03: only shown once the guardian has confirmed their mobile in this visit.
            'learner' => $verified && $consent->status === GuardianConsent::CONSENTED ? [
                'name' => $minor->name,
                'status' => $minor->status->value,
                'courses' => Enrollment::with('course:id,title')->where('user_id', $minor->id)->get()
                    ->map(fn (Enrollment $e): array => ['title' => $e->course->title, 'completed' => $e->completed_at !== null]),
                'certificates' => Certificate::with('course:id,title')->where('user_id', $minor->id)->get()
                    ->map(fn (Certificate $c): array => ['course' => $c->course->title, 'code' => $c->code]),
            ] : null,
        ]);
    }

    public function sendCode(string $token, SmsGateway $sms): RedirectResponse
    {
        $consent = $this->find($token);

        if ($consent->code_sent_at !== null && $consent->code_sent_at->diffInSeconds(now()) < 60) {
            return back()->withErrors(['code' => 'Please wait a minute before asking for another code.']);
        }

        $code = CodeGenerator::sixDigits();
        $consent->update([
            'code_hash' => Hash::make($code), 'code_expires_at' => now()->addMinutes(10),
            'code_attempts' => 0, 'code_sent_at' => now(),
        ]);
        // Asked for by the guardian a moment ago, so it is sent even after an opt-out (S6-A2).
        $mobile = $consent->guardian_mobile;
        GuardedMessaging::essential(fn () => $sms->send($mobile, "Your Grassroots Enterprise guardian code is {$code}. It expires in 10 minutes."));

        return back()->with('status', 'code-sent');
    }

    public function verify(Request $request, string $token): RedirectResponse
    {
        $consent = $this->find($token);
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        if ($consent->code_hash === null || $consent->code_expires_at === null || $consent->code_expires_at->isPast() || $consent->code_attempts >= 5) {
            return back()->withErrors(['code' => 'This code has expired. Ask for a new one.']);
        }
        if (! Hash::check($data['code'], $consent->code_hash)) {
            $consent->increment('code_attempts');

            return back()->withErrors(['code' => 'That code is not right. Please check and try again.']);
        }

        $consent->update(['code_hash' => null, 'verified_at' => $consent->verified_at ?? now()]);
        $request->session()->put($this->sessionKey($consent), now()->addMinutes(self::VERIFIED_MINUTES)->timestamp);

        return back();
    }

    public function consent(Request $request, string $token): RedirectResponse
    {
        $consent = $this->find($token);
        abort_unless(self::verifiedInSession($request, $consent), 403);
        abort_if($consent->status === GuardianConsent::DECLINED, 410);

        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Please tick the box to agree.']);

        $consent->update(['status' => GuardianConsent::CONSENTED, 'consented_at' => now(), 'withdrawn_at' => null]);
        $consent->minor->forceFill(['status' => AccountStatus::Active])->save();
        app(RecordAuditEvent::class)->handle('guardian.consented', $consent);

        return back()->with('status', 'consented');
    }

    public function withdraw(Request $request, string $token): RedirectResponse
    {
        $consent = $this->find($token);
        abort_unless(self::verifiedInSession($request, $consent), 403);
        abort_unless($consent->status === GuardianConsent::CONSENTED, 409);

        $consent->update(['status' => GuardianConsent::WITHDRAWN, 'withdrawn_at' => now()]);
        // Withdrawing consent pauses the account until a guardian consents again.
        $consent->minor->forceFill(['status' => AccountStatus::PendingGuardian])->save();
        app(RecordAuditEvent::class)->handle('guardian.withdrawn', $consent);

        return back()->with('status', 'withdrawn');
    }

    private function find(string $token): GuardianConsent
    {
        $consent = GuardianConsent::findByToken($token);
        abort_if($consent === null, 404);

        return $consent;
    }

    private function sessionKey(GuardianConsent $consent): string
    {
        return 'guardian_verified.'.$consent->id;
    }

    /** Whether the guardian confirmed their mobile with a code in this visit. Also used for offer approvals (S19.2). */
    public static function verifiedInSession(Request $request, GuardianConsent $consent): bool
    {
        return (int) $request->session()->get('guardian_verified.'.$consent->id, 0) > now()->timestamp;
    }
}
