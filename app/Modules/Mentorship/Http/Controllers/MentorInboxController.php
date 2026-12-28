<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Assistance;
use App\Modules\Learning\Support\LearningRecord;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Support\AcceptancePdf;
use App\Modules\Mentorship\Support\ApplicationThread;
use App\Modules\Mentorship\Support\GoalRollup;
use App\Modules\Mentorship\Support\JourneyCertificates;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Ai\DashboardCopilot;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Support\ReadinessScore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** ME-05 Mentor dashboard, ME-06 Applications inbox, ME-07 Application review. */
class MentorInboxController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $mentor = $this->mentor($request);
        $profile = MentorProfile::where('user_id', $mentor->id)->first();

        return Inertia::render('mentorship/dashboard', [
            'briefing' => DashboardCopilot::state($mentor, 'mentor'),
            'capacity' => $profile->capacity ?? 0,
            'toBeShown' => MentorVetting::toBeShown($mentor),
            'active' => MentorCapacity::active($mentor),
            // QA 23 Dec: only applications waiting for the mentor's reply, not questions waiting on the team.
            'waiting' => MentorshipRequest::where('mentor_id', $mentor->id)->where('status', 'open')->count(),
            'waitlisted' => MentorshipRequest::where('mentor_id', $mentor->id)->where('status', 'waitlisted')->count(),
            'goals' => GoalRollup::for(Mentorship::where('mentor_id', $mentor->id)->where('status', 'active')->pluck('team_id')),
            'teams' => Mentorship::with(['team.members:id,name', 'team.ventures:id,team_id,name,slug'])->where('mentor_id', $mentor->id)->where('status', 'active')->get()
                ->map(fn (Mentorship $m): array => [
                    'slug' => $m->team->slug, 'name' => $m->team->name, 'since' => $m->started_at->format('j M Y'),
                    'members' => $m->team->members->pluck('name'), 'venture' => $m->team->ventures->first()?->name,
                    'lastMessageAt' => DB::table('conversations')->join('conversation_participants', 'conversations.id', '=', 'conversation_participants.conversation_id')
                        ->where('conversation_participants.user_id', $mentor->id)->whereIn('conversations.id', DB::table('conversation_participants')->whereIn('user_id', $m->team->members->pluck('id'))->select('conversation_id'))
                        ->max('conversations.last_message_at'),
                ]),
        ]);
    }

    public function index(Request $request): Response
    {
        $mentor = $this->mentor($request);
        $rows = MentorshipRequest::with('team:id,name,slug,sector,province')->where('mentor_id', $mentor->id)
            ->whereIn('status', MentorshipRequest::OPEN)->orderByRaw("case status when 'waitlisted' then 1 else 0 end")->orderBy('expires_at')->get();

        // S29 Applications that closed in the last 30 days without this mentor's decision, so nothing is left hanging.
        $closed = MentorshipRequest::with('team:id,name')->where('mentor_id', $mentor->id)->whereNotNull('closed_reason')
            ->where('updated_at', '>=', now()->subDays(30))->latest('updated_at')->limit(20)->get();

        return Inertia::render('mentorship/inbox', [
            'closed' => $closed->map(fn (MentorshipRequest $r): array => [
                'id' => $r->id, 'team' => $r->team->name, 'reason' => MentorshipRequest::CLOSED_REASONS[$r->closed_reason] ?? $r->closed_reason,
                'at' => $r->updated_at?->format('j M'),
            ])->values(),
            'requests' => $rows->map(fn (MentorshipRequest $r): array => [
                'id' => $r->id, 'team' => $r->team->name, 'sector' => $r->team->sector, 'province' => $r->team->province,
                'status' => $r->status, 'match' => $r->match_score, 'daysLeft' => max(0, (int) now()->diffInDays($r->expires_at, false)),
                'waitlistPosition' => $r->waitlistPosition(),
            ]),
            'hasRoom' => ($p = MentorProfile::where('user_id', $mentor->id)->first()) !== null && MentorCapacity::hasRoom($p),
        ]);
    }

    public function show(Request $request, MentorshipRequest $mentorshipRequest): Response
    {
        $mentor = $this->mentor($request);
        abort_unless($mentorshipRequest->mentor_id === $mentor->id, 403);
        $mentorshipRequest->load(['team.members:id,name', 'venture']);
        $venture = $mentorshipRequest->venture;
        $profile = MentorProfile::where('user_id', $mentor->id)->first();

        return Inertia::render('mentorship/review', [
            'request' => [
                'id' => $mentorshipRequest->id, 'status' => $mentorshipRequest->status, 'pitch' => $mentorshipRequest->pitch,
                'closedReason' => $mentorshipRequest->closed_reason !== null ? (MentorshipRequest::CLOSED_REASONS[$mentorshipRequest->closed_reason] ?? null) : null,
                'videoUrl' => $mentorshipRequest->video_url, 'match' => $mentorshipRequest->match_score,
                'question' => $mentorshipRequest->question, 'answer' => $mentorshipRequest->answer,
                'submittedAt' => $mentorshipRequest->submitted_at->format('j M Y'), 'expiresAt' => $mentorshipRequest->expires_at->format('j M Y'),
                // S19.2 the terms the team accepted, and whether a guardian still has to approve them.
                'terms' => $mentorshipRequest->offer_terms['summary'] ?? null,
                'waitingForGuardian' => $mentorshipRequest->guardian_required && $mentorshipRequest->guardian_approved_at === null,
            ],
            'team' => $mentorshipRequest->team->only(['name', 'description', 'sector', 'province', 'stage', 'languages']) + ['members' => $mentorshipRequest->team->members->pluck('name'),
                // S25 Part C The certificate no longer blocks applying, so the mentor sees whether the applicant has it.
                'foundation' => ($lead = User::find($mentorshipRequest->submitted_by)) !== null && LearningRecord::hasFoundationCertificate($lead),
                'helpWanted' => array_map(fn (string $h): string => Assistance::OPTIONS[$h] ?? $h, (array) Profile::where('user_id', $mentorshipRequest->submitted_by)->first()?->assistance)],
            'venture' => $venture === null ? null : [
                'name' => $venture->name, 'tagline' => $venture->tagline,
                'readiness' => ReadinessScore::for($venture, Pitch::where('venture_id', $venture->id)->first())['score'],
            ],
            // S37 The application as a conversation.
            'entries' => ApplicationThread::entries($mentorshipRequest->loadMissing('mentor:id,name'), 'mentor'),
            'stage' => ApplicationThread::stage($mentorshipRequest),
            'stages' => ApplicationThread::STAGES,
            'hasRoom' => $profile !== null && MentorCapacity::hasRoom($profile),
            'reasons' => MentorshipRequest::DECLINE_REASONS,
        ]);
    }

    public function decide(Request $request, MentorshipRequest $mentorshipRequest): RedirectResponse
    {
        $mentor = $this->mentor($request);
        abort_unless($mentorshipRequest->mentor_id === $mentor->id, 403);
        abort_unless(in_array($mentorshipRequest->status, MentorshipRequest::OPEN, true), 409);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline', 'waitlist', 'question'])],
            'reason' => ['required_if:decision,decline', 'nullable', Rule::in(array_keys(MentorshipRequest::DECLINE_REASONS))],
            'note' => ['required_if:decision,decline', 'required_if:decision,question', 'nullable', 'string', 'max:2000'],
        ], ['note.required_if' => 'Add a short note so the team knows what to do next.']);

        $team = $mentorshipRequest->team;
        $notifier = app(Notifier::class);
        $teamUrl = '/teams/'.$team->slug;

        if ($data['decision'] === 'accept') {
            $profile = MentorProfile::where('user_id', $mentor->id)->firstOrFail();
            if (! MentorCapacity::hasRoom($profile)) {
                return back()->withErrors(['decision' => 'You are at your capacity of '.$profile->capacity.' teams. Waitlist this team or raise your capacity.']);
            }
            if ($team->activeMentorship() !== null) {
                return back()->withErrors(['decision' => 'This team already has a mentor.']);
            }
            if ($mentorshipRequest->guardian_required && $mentorshipRequest->guardian_approved_at === null) {
                return back()->withErrors(['decision' => 'The applicant is under 18 and your terms ask for shares or revenue: wait for their guardian to approve.']);
            }

            DB::transaction(function () use ($mentorshipRequest, $team, $mentor, $notifier): void {
                $mentorshipRequest->update(['status' => 'accepted', 'responded_at' => now()]);
                Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'mentorship_request_id' => $mentorshipRequest->id, 'started_at' => now()]);

                // Accepting one mentor withdraws the team's other open applications.
                $others = $team->requests()->whereIn('status', MentorshipRequest::OPEN)->where('id', '!=', $mentorshipRequest->id)->with('mentor')->get();
                foreach ($others as $other) {
                    $other->update(['status' => 'withdrawn', 'closed_reason' => 'matched']);
                    $notifier->send($other->mentor, Category::Applications, $team->name.' found a mentor', 'Their application to you closed automatically; there is nothing to do.', '/mentor/inbox');
                }
            });
            app(RecordAuditEvent::class)->handle('mentorship.accepted', $mentorshipRequest);
            // S47 Acceptance certificates for every member and the mentor, and the acceptance document.
            if (($accepted = Mentorship::where('mentorship_request_id', $mentorshipRequest->id)->first()) !== null) {
                JourneyCertificates::accepted($mentorshipRequest, $accepted);
                app(AcceptancePdf::class)->issue($mentorshipRequest, $accepted, $mentor);
            }
            foreach ($team->members as $member) {
                $notifier->send($member, Category::Mentoring, $mentor->name.' is now your mentor', 'Say hello and plan your first session.', '/messages?to='.$mentor->id, 'Message mentor', urgent: true);
            }
        } else {
            $update = match ($data['decision']) {
                'decline' => ['status' => 'declined', 'decline_reason' => $data['reason'], 'decline_note' => $data['note'], 'responded_at' => now()],
                'waitlist' => ['status' => 'waitlisted', 'responded_at' => now()],
                default => ['status' => 'question', 'question' => $data['note'], 'answer' => null],
            };
            $mentorshipRequest->update($update);
            $title = match ($data['decision']) {
                'decline' => $mentor->name.' declined your application',
                'waitlist' => $mentor->name.' added you to the waitlist (place '.$mentorshipRequest->waitlistPosition().')',
                default => $mentor->name.' asked your team a question',
            };
            foreach ($team->members as $member) {
                if ($data['decision'] === 'decline') {
                    // S29 A no always reaches the student by email, with the reason, and frees a place to apply to another mentor.
                    $reason = MentorshipRequest::DECLINE_REASONS[$data['reason']] ?? null;
                    $notifier->send($member, Category::Applications, $title, trim(($reason ? 'Reason: '.$reason.'. ' : '').($data['note'] ?? '')
                        .' You can now apply to another mentor (up to '.MentorshipRequest::MAX_OPEN.' at a time).'), '/mentors/for-you', 'Apply to another mentor', alwaysEmail: true);
                } else {
                    // QA 23 Dec: a question is answered on Mentors for you, under Your applications.
                    $notifier->send($member, Category::Applications, $title, $data['note'] ?? null,
                        $data['decision'] === 'question' ? '/mentors/applications/'.$mentorshipRequest->id : $teamUrl, $data['decision'] === 'question' ? 'Answer' : 'View');
                }
            }
        }

        // S54 Say what happened, not just "Saved.".
        return to_route('mentorship.inbox')->with('status', match ($data['decision']) {
            'accept' => 'Team accepted. Their workspace is open.',
            'question' => 'Question sent to the team.',
            'waitlist' => 'Team added to your waitlist.',
            default => 'Team declined. They were told why.',
        });
    }

    private function mentor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole(Role::Mentor->value), 403);

        return $user;
    }
}
