<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Identity\Support\Industries;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Enums\VentureStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** ST-05 Team set-up: create, invite by link or code, join, leave. */
class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('teams/index', [
            'teams' => $user->teams()->withCount('members')->get()->map(fn (Team $t): array => [
                'slug' => $t->slug, 'name' => $t->name, 'members' => $t->getAttribute('members_count'),
                'role' => $t->getRelationValue('pivot')?->role, 'mentor' => $t->activeMentorship()?->mentor->name,
            ]),
            'options' => $this->options(),
            'code' => $request->query('code'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $this->validateTeam($request);

        $team = DB::transaction(function () use ($user, $data): Team {
            $team = Team::create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'invite_code' => Team::newInviteCode(), 'created_by' => $user->id]);
            $team->members()->attach($user->id, ['role' => 'lead', 'joined_at' => now()]);

            return $team;
        });

        return to_route('mentorship.teams.show', $team);
    }

    public function show(Request $request, Team $team): Response|RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($team->isMember($user) || $user->can('staff') || $team->activeMentorship()?->mentor_id === $user->id, 403);
        $team->load('members:id,name');
        $mentorship = $team->activeMentorship();
        $inWorkspace = $request->routeIs('mentorship.workspace.team');
        // S41b Once a mentor has accepted, everything about the team lives in its workspace.
        if ($mentorship !== null && ! $inWorkspace) {
            return to_route('mentorship.workspace.overview', $team);
        }
        abort_if($inWorkspace && $mentorship === null, 404);

        return Inertia::render('teams/show', [
            'workspace' => $inWorkspace ? Workspace::frame($team, $user) : null,
            'team' => $team->only(['slug', 'name', 'description', 'sector', 'province', 'stage', 'languages']) + [
                'inviteCode' => $team->isLead($user) ? $team->invite_code : null,
                'inviteLink' => $team->isLead($user) ? route('mentorship.teams.index', ['code' => $team->invite_code]) : null,
                'isLead' => $team->isLead($user), 'isMember' => $team->isMember($user),
            ],
            'members' => $team->members->map(fn (User $m): array => ['id' => $m->id, 'name' => $m->name, 'role' => $m->getRelationValue('pivot')?->role]),
            'mentor' => $mentorship === null ? null : ['name' => $mentorship->mentor->name, 'since' => $mentorship->started_at->format('j M Y'), 'id' => $mentorship->mentor_id],
            'requests' => $team->requests()->with('mentor:id,name')->latest('id')->get()->map(fn (MentorshipRequest $r): array => [
                'id' => $r->id, 'mentor' => $r->mentor->name, 'status' => $r->status, 'submittedAt' => $r->submitted_at->toDateString(),
                'expiresAt' => $r->expires_at->toDateString(), 'question' => $r->question, 'answer' => $r->answer,
                'declineReason' => $r->decline_reason !== null ? MentorshipRequest::DECLINE_REASONS[$r->decline_reason] ?? $r->decline_reason : null,
                'declineNote' => $r->decline_note, 'waitlistPosition' => $r->waitlistPosition(),
            ]),
            'openCount' => $team->requests()->whereIn('status', MentorshipRequest::OPEN)->count(),
            'maxOpen' => MentorshipRequest::MAX_OPEN,
            'options' => $this->options(),
            'goals' => $team->goals()->get()->map(fn (TeamGoal $g): array => [
                'id' => $g->id, 'title' => $g->title, 'metric' => $g->metric, 'target' => (float) $g->target, 'current' => (float) $g->current,
                'dueOn' => $g->due_on?->toDateString(), 'progress' => $g->progress(), 'status' => $g->status(), 'projection' => $g->projection(),
            ]),
            'metrics' => TeamGoal::METRICS,
            'templates' => TeamGoal::TEMPLATES[$team->stage ?? 'idea'] ?? TeamGoal::TEMPLATES['idea'],
            'maxGoals' => TeamGoal::MAX_OPEN,
            'hasWorkspace' => $mentorship !== null,
            'canEditGoals' => $team->isMember($user) || $mentorship?->mentor_id === $user->id,
        ]);
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->isLead($this->user($request)), 403);
        $team->update($this->validateTeam($request));

        return back();
    }

    public function join(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);
        $team = Team::where('invite_code', Str::upper($data['code']))->first();

        if ($team === null) {
            return back()->withErrors(['code' => 'That code does not match a team. Check it with your team lead.']);
        }
        if ($team->isMember($user)) {
            return to_route('mentorship.teams.show', $team);
        }
        if ($team->members()->count() >= Team::MAX_MEMBERS) {
            return back()->withErrors(['code' => 'This team is full.']);
        }

        $team->members()->attach($user->id, ['role' => 'member', 'joined_at' => now()]);
        foreach ($team->members()->wherePivot('role', 'lead')->get() as $lead) {
            app(Notifier::class)->send($lead, Category::Mentoring, $user->name.' joined '.$team->name, null, '/teams/'.$team->slug, 'View team');
        }

        return to_route('mentorship.teams.show', $team);
    }

    public function removeMember(Request $request, Team $team, User $member): RedirectResponse
    {
        $user = $this->user($request);
        $self = $member->id === $user->id;
        abort_unless($self || $team->isLead($user), 403);

        if ($team->isLead($member) && $team->members()->wherePivot('role', 'lead')->count() === 1 && $team->members()->count() > 1) {
            return back()->withErrors(['member' => 'Make someone else the lead before leaving.']);
        }
        $team->members()->detach($member->id);

        return $self ? to_route('mentorship.teams.index') : back();
    }

    public function makeLead(Request $request, Team $team, User $member): RedirectResponse
    {
        abort_unless($team->isLead($this->user($request)) && $team->isMember($member), 403);
        $team->members()->updateExistingPivot($member->id, ['role' => 'lead']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validateTeam(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sector' => ['nullable', Rule::in(Industries::slugs())],
            'province' => ['nullable', Rule::enum(Province::class)],
            'stage' => ['nullable', Rule::enum(VentureStage::class)],
            'languages' => ['nullable', 'array'],
            'languages.*' => [Rule::in(ProfileWizardController::LANGUAGES)],
        ]);
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'sectors' => Industries::slugs(), 'languages' => ProfileWizardController::LANGUAGES,
            'provinces' => Province::options(), 'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases()),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
