<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\MatchScore;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** ST-08 Apply to a mentor and ST-09 application tracker actions. */
class MentorshipRequestController extends Controller
{
    public function create(Request $request, Team $team, MentorProfile $mentor): Response|RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($team->isLead($user), 403);
        abort_unless(MentorVetting::listed()->whereKey($mentor->id)->exists(), 404);

        $venture = $team->ventures()->with('pitch')->first();

        return Inertia::render('teams/apply', [
            'team' => ['slug' => $team->slug, 'name' => $team->name],
            'mentor' => ['id' => $mentor->id, 'name' => $mentor->user->name, 'headline' => $mentor->headline, 'accepting' => MentorCapacity::hasRoom($mentor)],
            'match' => MatchScore::for($team, $mentor),
            'blockers' => self::blockers($team, $user, $mentor),
            'ventures' => $team->ventures()->get(['id', 'name']),
            'suggestedPitch' => trim(collect([$venture?->pitch?->problem, $venture?->pitch?->solution, $venture?->pitch?->traction])->filter()->implode("\n\n")),
            'maxOpen' => MentorshipRequest::MAX_OPEN,
            // S19.2 the mentor's published terms, accepted with the application.
            'offer' => MentorOffers::card($mentor->user_id),
            'needsGuardian' => MentorOffers::isMinor($user) && (MentorOffers::forMentor($mentor->user_id)?->asksForSomething() ?? false),
        ]);
    }

    public function store(Request $request, Team $team, MentorProfile $mentor): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($team->isLead($user), 403);
        abort_unless(MentorVetting::listed()->whereKey($mentor->id)->exists(), 404);

        $blockers = self::blockers($team, $user, $mentor);
        if ($blockers !== []) {
            return back()->withErrors(['apply' => $blockers[0]]);
        }

        $data = $request->validate([
            'pitch' => ['required', 'string', 'min:80', 'max:3000'],
            'video_url' => ['nullable', 'url:https', 'max:300', 'regex:/^https:\/\/(www\.)?(youtube\.com|youtu\.be|vimeo\.com)\//'],
            'venture_id' => ['nullable', Rule::exists('ventures', 'id')->where('team_id', $team->id)],
            'accept_terms' => (MentorOffers::forMentor($mentor->user_id)?->asksForSomething() ?? false) ? ['accepted'] : ['nullable'],
        ], ['pitch.min' => 'Tell the mentor a bit more (at least 80 characters).', 'video_url.regex' => 'Use a YouTube or Vimeo link.',
            'accept_terms.required' => 'Read the mentor\'s terms and tick the box to accept them.', 'accept_terms.accepted' => 'Read the mentor\'s terms and tick the box to accept them.']);
        unset($data['accept_terms']);
        self::submit($team, $user, $mentor, $data);

        return to_route('mentorship.teams.show', $team)->with('status', 'applied');
    }

    /**
     * S25 Part C Sends an application to a mentor: used by the full form and by one-click apply.
     *
     * @param  array<string, mixed>  $data  pitch, and optionally video_url and venture_id
     */
    public static function submit(Team $team, User $user, MentorProfile $mentor, array $data): MentorshipRequest
    {
        $offer = MentorOffers::forMentor($mentor->user_id);
        $guardian = $offer !== null && $offer->asksForSomething() && MentorOffers::isMinor($user);
        $match = MatchScore::for($team, $mentor);
        $req = MentorshipRequest::create($data + [
            'team_id' => $team->id, 'mentor_id' => $mentor->user_id, 'submitted_by' => $user->id, 'status' => 'open',
            'match_score' => $match['score'], 'submitted_at' => now(), 'expires_at' => now()->addDays(MentorshipRequest::REPLY_DAYS),
            'offer_terms' => $offer?->terms(), 'guardian_required' => $guardian,
        ]);
        if ($guardian) {
            GuardianOfferController::ask($user, $req);
        }

        app(Notifier::class)->send($mentor->user, Category::Applications, $team->name.' applied for mentoring', 'Please reply within '.MentorshipRequest::REPLY_DAYS.' days.', '/mentor/inbox/'.$req->id, 'Review', urgent: true);

        return $req;
    }

    public function answer(Request $request, MentorshipRequest $mentorshipRequest): RedirectResponse
    {
        abort_unless($mentorshipRequest->team->isMember($this->user($request)) && $mentorshipRequest->status === 'question', 403);
        $data = $request->validate(['answer' => ['required', 'string', 'max:2000']]);
        $mentorshipRequest->update(['answer' => $data['answer'], 'status' => 'open']);

        app(Notifier::class)->send($mentorshipRequest->mentor, Category::Applications, $mentorshipRequest->team->name.' answered your question', null, '/mentor/inbox/'.$mentorshipRequest->id, 'Review');

        return back();
    }

    public function withdraw(Request $request, MentorshipRequest $mentorshipRequest): RedirectResponse
    {
        abort_unless($mentorshipRequest->team->isLead($this->user($request)) && in_array($mentorshipRequest->status, MentorshipRequest::OPEN, true), 403);
        $mentorshipRequest->update(['status' => 'withdrawn', 'closed_reason' => 'withdrawn']);

        return back();
    }

    /**
     * What stops an application. S25 Part C The Foundation certificate no longer does: mentors see whether the
     * applicant has it, so a new student can apply straight after sign-up.
     *
     * @return list<string>
     */
    public static function blockers(Team $team, User $lead, MentorProfile $mentor): array
    {
        $blockers = [];
        if ($team->activeMentorship() !== null) {
            $blockers[] = 'Your team already has a mentor.';
        }
        if ($team->requests()->whereIn('status', MentorshipRequest::COUNTS_TO_LIMIT)->count() >= MentorshipRequest::MAX_OPEN) {
            $blockers[] = 'You already have '.MentorshipRequest::MAX_OPEN.' open applications. Wait for a reply or withdraw one.';
        }
        if ($team->requests()->where('mentor_id', $mentor->user_id)->whereIn('status', MentorshipRequest::OPEN)->exists()) {
            $blockers[] = 'You have already applied to this mentor.';
        }

        return $blockers;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
