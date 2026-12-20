<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\CodeGenerator;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Mentorship\Http\Controllers\GuardianOfferController;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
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

        return $this->page($consent, '/guardian/'.$token, self::verifiedInSession($request, $consent));
    }

    /**
     * QA GE-010 A signed-in guardian whose verified mobile is the one the child gave opens the same page from
     * their dashboard, without the private link: the account sign-in is the check.
     */
    public function mine(Request $request, GuardianConsent $consent): Response
    {
        $this->ownGuardian($request, $consent);

        return $this->page($consent, '/my-children/'.$consent->id, true);
    }

    public function consentMine(Request $request, GuardianConsent $consent): RedirectResponse
    {
        $this->ownGuardian($request, $consent);

        return $this->giveConsent($request, $consent);
    }

    public function withdrawMine(Request $request, GuardianConsent $consent): RedirectResponse
    {
        $this->ownGuardian($request, $consent);

        return $this->withdrawConsent($consent);
    }

    /** The signed-in person is this child's guardian: their verified mobile is the one the child gave. */
    public static function isOwnGuardian(?User $user, GuardianConsent $consent): bool
    {
        return $user !== null && $user->mobile !== null && $user->mobile_verified_at !== null
            && MobileNumber::normalise((string) $user->mobile) === $consent->guardian_mobile;
    }

    private function ownGuardian(Request $request, GuardianConsent $consent): void
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless(self::isOwnGuardian($user, $consent), 403);
    }

    private function page(GuardianConsent $consent, string $base, bool $verified): Response
    {
        $minor = $consent->minor;

        return Inertia::render('guardian/show', [
            'base' => $base,
            'guardianName' => $consent->guardian_name,
            'learnerFirstName' => Str::before($minor->name, ' '),
            'status' => $consent->status,
            'maskedMobile' => MobileNumber::mask($consent->guardian_mobile),
            'verified' => $verified,
            'consentedAt' => $consent->consented_at?->format('j M Y'),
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
                // QA E2E-55 What /p/child-safety promises guardians: the team, its mentor and the logged sessions.
                ...self::oversight($minor),
            ] : null,
            'decided' => $verified && $consent->status === GuardianConsent::CONSENTED ? MentorshipRequest::with(['mentor:id,name', 'team:id,name'])
                ->where('submitted_by', $minor->id)->where('guardian_required', true)->whereNotNull('guardian_approved_at')->latest('guardian_approved_at')->get()
                ->map(fn (MentorshipRequest $r): array => ['mentor' => $r->mentor->name, 'team' => $r->team->name, 'summary' => $r->offer_terms['summary'] ?? null,
                    'approved' => $r->guardian_approved_at?->format('j M Y')])->values()->all() : [],
            'signedIn' => $verified && str_starts_with($base, '/my-children'),
        ]);
    }

    /** @return array{team: array{name: string, mentor: string|null}|null, sessions: list<array{date: string, minutes: int, mentor: string, status: string}>} */
    private static function oversight(User $minor): array
    {
        $team = Team::whereHas('members', fn ($q) => $q->where('users.id', $minor->id))->first();
        $mentorship = $team === null ? null : Mentorship::with('mentor:id,name')->where('team_id', $team->id)->latest('id')->first();

        return [
            'team' => $team === null ? null : ['name' => $team->name, 'mentor' => $mentorship?->mentor?->name],
            'sessions' => $team === null ? [] : Meeting::with('mentorship.mentor:id,name')->where('team_id', $team->id)->where('starts_at', '<=', now())
                ->latest('starts_at')->limit(10)->get()
                ->map(fn (Meeting $m): array => ['date' => $m->starts_at->format('j M Y H:i'), 'minutes' => $m->minutes, 'mentor' => $m->mentorship->mentor->name,
                    'status' => $m->status])->values()->all(),
        ];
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

        return $this->giveConsent($request, $consent);
    }

    private function giveConsent(Request $request, GuardianConsent $consent): RedirectResponse
    {
        abort_if($consent->status === GuardianConsent::DECLINED, 410);

        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Please tick the box to agree.']);

        $consent->update(['status' => GuardianConsent::CONSENTED, 'consented_at' => now(), 'withdrawn_at' => null]);
        $consent->minor->forceFill(['status' => AccountStatus::Active])->save();
        // S24 POPIA section 35: the guardian's agreement is the permission to hold the child's information.
        DataConsent::grant($consent->minor, 'guardian');
        app(RecordAuditEvent::class)->handle('guardian.consented', $consent);

        return back()->with('status', 'consented');
    }

    public function withdraw(Request $request, string $token): RedirectResponse
    {
        $consent = $this->find($token);
        abort_unless(self::verifiedInSession($request, $consent), 403);

        return $this->withdrawConsent($consent);
    }

    private function withdrawConsent(GuardianConsent $consent): RedirectResponse
    {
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
