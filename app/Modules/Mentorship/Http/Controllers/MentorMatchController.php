<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Profile;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\ApplicationThread;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorMatches;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S25 Part C "Mentors for you": the best-matching vetted mentors for a student's idea, with one-click apply. Several
 * applications at a time (up to the usual limit); when one mentor accepts, the others close and those mentors are told.
 */
class MentorMatchController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->innovator($request);
        $team = $this->team($user);

        return Inertia::render('mentorship/for-you', [
            'team' => ['slug' => $team->slug, 'name' => $team->name, 'idea' => $team->description, 'sector' => $team->sector],
            'mentors' => MentorMatches::for($user, $team),
            'mentor' => ($m = $team->activeMentorship()) === null ? null : ['name' => $m->mentor->name, 'userId' => $m->mentor_id,
                'since' => $m->started_at->format('j M Y'), 'headline' => MentorProfile::where('user_id', $m->mentor_id)->value('headline')],
            'open' => $team->requests()->whereIn('status', MentorshipRequest::COUNTS_TO_LIMIT)->count(),
            // S29 The student's live applications, with days left and a withdraw button, on this page.
            'applications' => $team->requests()->with('mentor:id,name')->whereIn('status', MentorshipRequest::OPEN)->orderBy('expires_at')->get()
                ->map(fn (MentorshipRequest $r): array => [
                    'id' => $r->id, 'href' => '/mentors/applications/'.$r->id, 'mentor' => $r->mentor->name, 'status' => $r->status, 'question' => $r->status === 'question' ? $r->question : null,
                    'daysLeft' => max(0, (int) ceil(now()->diffInHours($r->expires_at, false) / 24)),
                    'canWithdraw' => $team->isLead($user),
                ])->values(),
            'replyDays' => MentorshipRequest::REPLY_DAYS,
            'maxOpen' => MentorshipRequest::MAX_OPEN,
            'pitch' => MentorMatches::pitch($user, $team),
        ]);
    }

    public function apply(Request $request, MentorProfile $mentor): RedirectResponse
    {
        $user = $this->innovator($request);
        $team = $this->team($user);
        abort_unless(MentorVetting::listed()->whereKey($mentor->id)->exists(), 404);
        $offer = MentorOffers::forMentor($mentor->user_id);
        if ($offer !== null && $offer->asksForSomething()) {
            // Terms that ask for shares or revenue are read and accepted on the full form.
            return to_route('mentorship.requests.create', [$team, $mentor]);
        }
        $blockers = MentorshipRequestController::blockers($team, $user, $mentor);
        if (! MentorCapacity::hasRoom($mentor)) {
            $blockers[] = $mentor->user->name.' is not taking new teams right now.';
        }
        if ($blockers !== []) {
            return back()->withErrors(['apply' => $blockers[0]]);
        }
        $data = $request->validate(['pitch' => ['nullable', 'string', 'min:80', 'max:3000']],
            ['pitch.min' => 'Tell the mentor a bit more (at least 80 characters).']);

        MentorshipRequestController::submit($team, $user, $mentor, ['pitch' => $data['pitch'] ?? MentorMatches::pitch($user, $team)]);
        app(RecordAuditEvent::class)->handle('mentorship.quick_apply', $team, [], ['mentor' => $mentor->user_id]);

        return back()->with('status', 'applied');
    }

    /** S37 One application as a conversation, for the team: pitch, question, answer, decision, and the reply box. */
    public function application(Request $request, MentorshipRequest $mentorshipRequest): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $mentorshipRequest->team->isMember($user), 403);
        $mentorshipRequest->load('mentor:id,name', 'team:id,name,slug');
        $profile = MentorProfile::where('user_id', $mentorshipRequest->mentor_id)->first();

        return Inertia::render('mentorship/application', [
            'request' => [
                'id' => $mentorshipRequest->id, 'status' => $mentorshipRequest->status,
                'daysLeft' => in_array($mentorshipRequest->status, MentorshipRequest::OPEN, true) ? max(0, (int) ceil(now()->diffInHours($mentorshipRequest->expires_at, false) / 24)) : null,
                'canWithdraw' => $mentorshipRequest->team->isLead($user) && in_array($mentorshipRequest->status, MentorshipRequest::OPEN, true),
                'canAnswer' => $mentorshipRequest->status === 'question',
            ],
            'mentor' => ['id' => $profile?->id, 'name' => $mentorshipRequest->mentor->name, 'headline' => $profile?->headline],
            'entries' => ApplicationThread::entries($mentorshipRequest, 'team'),
            'stage' => ApplicationThread::stage($mentorshipRequest),
            'stages' => ApplicationThread::STAGES,
        ]);
    }

    private function innovator(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasAnyRole([Role::Student->value, Role::Founder->value]), 403);

        return $user;
    }

    /** The person's idea team; people who joined before S25 get one made from their profile. */
    private function team(User $user): Team
    {
        return MentorMatches::teamFor($user) ?? MentorMatches::soloTeam($user, Profile::firstOrCreate(['user_id' => $user->id]));
    }
}
