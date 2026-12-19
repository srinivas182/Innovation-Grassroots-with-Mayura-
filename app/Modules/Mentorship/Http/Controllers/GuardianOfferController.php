<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Controllers\GuardianController;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * S19.2 An under-18 who applies to a mentor whose offer asks for shares or revenue needs their
 * guardian's approval before the mentor can accept. The guardian approves on their own page,
 * after confirming their mobile with a code.
 */
class GuardianOfferController extends Controller
{
    /** @return list<array<string, mixed>> */
    public static function pending(int $minorId): array
    {
        return MentorshipRequest::with(['mentor:id,name', 'team:id,name'])->where('submitted_by', $minorId)->where('guardian_required', true)
            ->whereNull('guardian_approved_at')->whereIn('status', MentorshipRequest::OPEN)->get()
            ->map(fn (MentorshipRequest $r): array => ['id' => $r->id, 'mentor' => $r->mentor->name, 'team' => $r->team->name, 'terms' => $r->offer_terms])->values()->all();
    }

    /** Sends the guardian a fresh link to their page (links are stored hashed, so a new one is issued). */
    public static function ask(User $minor, MentorshipRequest $request): void
    {
        $consent = GuardianConsent::where('minor_id', $minor->id)->where('status', GuardianConsent::CONSENTED)->latest('consented_at')->first();
        if ($consent === null) {
            return;
        }
        $token = Str::random(48);
        $consent->update(['token_hash' => hash('sha256', $token)]);
        $first = Str::before($minor->name, ' ');
        $mentor = $request->mentor->name;
        app(SmsGateway::class)->send($consent->guardian_mobile, "{$first} wants mentoring from {$mentor}, who asks for a share if the venture goes to market. Please read and approve or decline: ".route('identity.guardian.show', $token));
    }

    public function decide(Request $request, string $token, MentorshipRequest $mentorshipRequest): RedirectResponse
    {
        $consent = GuardianConsent::findByToken($token);
        abort_if($consent === null || $consent->status !== GuardianConsent::CONSENTED, 404);
        abort_unless(GuardianController::verifiedInSession($request, $consent), 403);

        return $this->decideFor($request, $consent, $mentorshipRequest);
    }

    /** QA GE-010 The same decision from the signed-in guardian's own page. */
    public function decideMine(Request $request, GuardianConsent $consent, MentorshipRequest $mentorshipRequest): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($consent->status === GuardianConsent::CONSENTED && GuardianController::isOwnGuardian($user, $consent), 403);

        return $this->decideFor($request, $consent, $mentorshipRequest);
    }

    private function decideFor(Request $request, GuardianConsent $consent, MentorshipRequest $mentorshipRequest): RedirectResponse
    {
        abort_unless($mentorshipRequest->submitted_by === $consent->minor_id && $mentorshipRequest->guardian_required && $mentorshipRequest->guardian_approved_at === null, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'decline'])]]);

        if ($data['decision'] === 'approve') {
            $mentorshipRequest->update(['guardian_approved_at' => now()]);
            app(Notifier::class)->send($mentorshipRequest->mentor, Category::Applications, 'A guardian approved '.$mentorshipRequest->team->name.'\'s application',
                'You can now accept it.', '/mentor/inbox/'.$mentorshipRequest->id, 'Review');
        } else {
            $mentorshipRequest->update(['status' => 'withdrawn']);
            app(Notifier::class)->send($consent->minor, Category::Applications, 'Your guardian did not approve the terms', 'Your application to '.$mentorshipRequest->mentor->name.' was withdrawn. You can apply to a mentor who asks for nothing in return.', '/mentors');
        }
        app(RecordAuditEvent::class)->handle('guardian.offer_'.$data['decision'], $mentorshipRequest);

        return back();
    }
}
