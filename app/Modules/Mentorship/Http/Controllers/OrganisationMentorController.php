<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\OrganisationJoinRequest;
use App\Modules\Ecosystem\Support\OrganisationJoins;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorRating;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Mentorship\Support\OrganisationMentorStats;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S19.3 A support organisation's own mentor community: invite mentors by email or a code, see how
 * each is doing, and the mentors' side (accept, choose a home organisation, leave). Teams rate
 * their mentoring once a month.
 */
class OrganisationMentorController extends Controller
{
    public function index(Request $request, Organisation $organisation): Response
    {
        $this->admin($request, $organisation);

        return Inertia::render('organisations/mentors', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name, 'code' => $organisation->mentor_code],
            'mentors' => OrganisationMentorStats::rows($organisation),
            'quietDays' => OrganisationMentorStats::QUIET_DAYS,
            // S61 Township jobs story: winning and shortlisted challenge teams with no mentor yet, to match with one of ours.
            'finalists' => ChallengeSubmission::with(['challenge:id,title,slug,organisation_id', 'challenge.organisation:id,name', 'team:id,name,slug'])
                ->whereIn('status', ['winner', 'shortlisted'])->whereNotNull('team_id')
                ->whereHas('challenge', fn ($q) => $q->whereNotNull('winners_announced_at'))
                ->whereDoesntHave('team.mentorships', fn ($q) => $q->where('status', 'active'))
                ->latest('id')->limit(20)->get()
                ->map(fn (ChallengeSubmission $s): array => ['id' => $s->id, 'team' => $s->team->name, 'teamSlug' => $s->team->slug, 'title' => $s->title, 'summary' => $s->summary,
                    'status' => $s->status, 'challenge' => $s->challenge->title, 'host' => $s->challenge->organisation->name])->values(),
            // S25 Part B Mentors and students who asked to belong to this organisation at sign-up.
            'joinRequests' => OrganisationJoinRequest::with('user:id,name')->where('organisation_id', $organisation->id)
                ->where('status', OrganisationJoinRequest::REQUESTED)->oldest()->get()
                ->map(fn (OrganisationJoinRequest $r): array => ['id' => $r->id, 'name' => $r->user->name, 'kind' => $r->kind,
                    'asked' => $r->created_at->format('j M Y'), 'mentorStatus' => $r->kind === OrganisationJoinRequest::MENTOR ? MentorVetting::statusFor($r->user) : null])->values(),
        ]);
    }

    /**
     * S61 Match a challenge finalist team with one of this organisation's active mentors who has room. The mentor and the
     * team are told; the team's open mentor applications are withdrawn.
     */
    public function matchFinalist(Request $request, Organisation $organisation, ChallengeSubmission $submission): RedirectResponse
    {
        $this->admin($request, $organisation);
        abort_unless(in_array($submission->status, ['winner', 'shortlisted'], true) && $submission->team !== null, 404);
        $data = $request->validate(['mentor_id' => ['required', 'integer']], ['mentor_id.required' => 'Choose one of your mentors.']);
        $membership = OrganisationMentor::where('organisation_id', $organisation->id)->where('mentor_id', $data['mentor_id'])->where('status', OrganisationMentor::ACTIVE)->first();
        $profile = MentorVetting::listed()->where('user_id', $data['mentor_id'])->first();
        if ($membership === null || $profile === null || ! MentorCapacity::hasRoom($profile)) {
            return back()->withErrors(['mentor_id' => 'Choose one of your vetted mentors with free capacity.']);
        }
        $team = $submission->team;
        if ($team->activeMentorship() !== null) {
            return back()->withErrors(['mentor_id' => 'This team already has a mentor.']);
        }
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $profile->user_id, 'started_at' => now()]);
        $team->requests()->whereIn('status', ['open', 'question', 'waitlisted'])->update(['status' => 'withdrawn']);
        app(RecordAuditEvent::class)->handle('organisation.finalist_matched', $submission, [], ['organisation' => $organisation->id, 'mentor' => $profile->user_id]);
        $notifier = app(Notifier::class);
        $notifier->send($profile->user, Category::Mentoring, 'You have been matched with '.$team->name, 'A finalist of "'.$submission->challenge->title.'", through '.$organisation->name.'.',
            '/mentor/dashboard', 'Open', urgent: true);
        foreach ($team->members as $member) {
            $notifier->send($member, Category::Mentoring, $profile->user->name.' is now your mentor', 'Matched by '.$organisation->name.' after the challenge.', '/teams/'.$team->slug, 'Open your team');
        }

        return back()->with('status', 'Matched. '.$profile->user->name.' and '.$team->name.' were told.');
    }

    /** S25 Part B An organisation admin approves or declines someone who asked to join at sign-up. */
    public function decideJoin(Request $request, Organisation $organisation, OrganisationJoinRequest $joinRequest): RedirectResponse
    {
        $user = $this->admin($request, $organisation);
        abort_unless($joinRequest->organisation_id === $organisation->id && $joinRequest->status === OrganisationJoinRequest::REQUESTED, 404);
        $data = $request->validate(['approve' => ['required', 'boolean']]);
        OrganisationJoins::decide($joinRequest, (bool) $data['approve'], $user);

        return back()->with('success', $joinRequest->user->name.($data['approve'] ? ' approved.' : ' declined.'));
    }

    public function invite(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->admin($request, $organisation);
        $data = $request->validate(['email' => ['required', 'email', Rule::exists('users', 'email')]],
            ['email.exists' => 'Ask them to create a free account first, or share your mentor code with them.']);
        $mentor = User::where('email', $data['email'])->firstOrFail();
        $membership = OrganisationMentor::firstOrNew(['organisation_id' => $organisation->id, 'mentor_id' => $mentor->id]);
        if ($membership->status === OrganisationMentor::ACTIVE) {
            return back()->withErrors(['email' => $mentor->name.' is already in your community.']);
        }
        $membership->fill(['status' => OrganisationMentor::INVITED, 'invited_by' => $user->id])->save();
        app(Notifier::class)->send($mentor, Category::Mentoring, $organisation->name.' invited you to their mentor community',
            $mentor->hasRole('mentor') ? 'Accept to mentor their students and innovators.' : 'Apply to mentor first; the invitation waits for you.', '/mentor/organisations', 'Open');
        app(RecordAuditEvent::class)->handle('organisation.mentor_invited', $organisation, [], ['mentor' => $mentor->id]);

        return back()->with('success', 'Invitation sent to '.$mentor->name.'.');
    }

    public function code(Request $request, Organisation $organisation): RedirectResponse
    {
        $this->admin($request, $organisation);
        do {
            $code = Str::upper(Str::random(8));
        } while (Organisation::where('mentor_code', $code)->exists());
        $organisation->update(['mentor_code' => $code]);

        return back();
    }

    public function remove(Request $request, Organisation $organisation, OrganisationMentor $membership): RedirectResponse
    {
        $this->admin($request, $organisation);
        abort_unless($membership->organisation_id === $organisation->id, 404);
        $membership->update(['status' => OrganisationMentor::LEFT]);
        MentorProfile::where('user_id', $membership->mentor_id)->where('home_organisation_id', $organisation->id)->update(['home_organisation_id' => null]);
        app(RecordAuditEvent::class)->handle('organisation.mentor_removed', $organisation, [], ['mentor' => $membership->mentor_id]);

        return back();
    }

    /** The mentor's side: invitations, memberships, joining by code and the home organisation. */
    public function mine(Request $request): Response
    {
        $user = $this->user($request);
        $home = MentorProfile::where('user_id', $user->id)->value('home_organisation_id');

        return Inertia::render('mentorship/organisations', [
            'memberships' => OrganisationMentor::with('organisation:id,name,slug')->where('mentor_id', $user->id)->where('status', '!=', OrganisationMentor::LEFT)->get()
                ->map(fn (OrganisationMentor $m): array => ['id' => $m->id, 'organisation' => $m->organisation->name, 'status' => $m->status,
                    'home' => $home === $m->organisation_id])->values(),
            'isMentor' => $user->hasRole('mentor'),
        ]);
    }

    public function join(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('mentor'), 403);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        $organisation = Organisation::where('mentor_code', Str::upper(trim($data['code'])))->whereNotNull('verified_at')->first();
        if ($organisation === null) {
            return back()->withErrors(['code' => 'That code is not right. Ask the organisation for their mentor code.']);
        }
        $this->activate(OrganisationMentor::firstOrNew(['organisation_id' => $organisation->id, 'mentor_id' => $user->id]), $user);

        return back()->with('success', 'You joined '.$organisation->name.'.');
    }

    public function respond(Request $request, OrganisationMentor $membership): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($membership->mentor_id === $user->id, 404);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline', 'leave', 'home'])]]);
        $profile = MentorProfile::where('user_id', $user->id)->first();

        if ($data['action'] === 'accept') {
            abort_unless($user->hasRole('mentor'), 403);
            $this->activate($membership, $user);
        } elseif ($data['action'] === 'home') {
            abort_unless($membership->status === OrganisationMentor::ACTIVE, 422);
            $profile?->update(['home_organisation_id' => $membership->organisation_id]);
        } else {
            $membership->update(['status' => OrganisationMentor::LEFT]);
            if ($profile !== null && $profile->home_organisation_id === $membership->organisation_id) {
                $profile->update(['home_organisation_id' => null]);
            }
        }

        return back();
    }

    /** A team member rates their mentoring, at most once a month (S19.3). */
    public function rate(Request $request, Team $team): RedirectResponse
    {
        $user = $this->user($request);
        $mentorship = $team->activeMentorship();
        abort_unless($mentorship !== null && $team->isMember($user), 403);
        $data = $request->validate(['score' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);
        $recent = MentorRating::where('mentorship_id', $mentorship->id)->where('user_id', $user->id)->where('created_at', '>=', now()->subDays(MentorRating::EVERY_DAYS))->first();
        $recent !== null ? $recent->update($data) : MentorRating::create($data + ['mentorship_id' => $mentorship->id, 'user_id' => $user->id]);

        return back()->with('success', 'Thank you. Your mentor sees the average, not who said what.');
    }

    private function activate(OrganisationMentor $membership, User $user): void
    {
        $membership->fill(['status' => OrganisationMentor::ACTIVE, 'joined_at' => $membership->joined_at ?? now()])->save();
        // The first organisation a mentor joins becomes their home; they can change it.
        MentorProfile::where('user_id', $user->id)->whereNull('home_organisation_id')->update(['home_organisation_id' => $membership->organisation_id]);
        app(RecordAuditEvent::class)->handle('organisation.mentor_joined', $membership);
    }

    private function admin(Request $request, Organisation $organisation): User
    {
        $user = $this->user($request);
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
