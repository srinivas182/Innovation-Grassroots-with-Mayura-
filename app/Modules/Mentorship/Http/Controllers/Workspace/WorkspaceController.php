<?php

namespace App\Modules\Mentorship\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\SessionAction;
use App\Modules\Mentorship\Models\SessionLog;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\TeamQuestion;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Mentorship\Models\WorkspaceFeedback;
use App\Modules\Mentorship\Support\CalendarLinks;
use App\Modules\Mentorship\Support\MeetingSlots;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Platform\Integrations\Contracts\VideoMeetings;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReadinessScore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** ST-10/ME-08 workspace overview, ST-12/ME-09 meetings, ST-13/ME-10 session log. */
class WorkspaceController extends Controller
{
    public const SUMMARY_PROMPT = 'You summarise a mentor\'s notes from a mentoring session with a South African student founder team. '
        .'Use plain English and short sentences. Write: a summary in 3 to 5 bullet points; then "Decisions" as bullets; then "Actions" as bullets with the owner if the notes name one. '
        .'Only use what is in the notes. Do not invent facts, numbers or names.';

    public function overview(Request $request, Team $team): Response|RedirectResponse
    {
        $user = $this->viewer($request, $team);
        $mentorship = Workspace::mentorship($team);
        if ($mentorship === null) {
            return to_route('mentorship.teams.show', $team)->with('status', 'workspace-needs-mentor');
        }
        $venture = $team->ventures()->with('pitch')->first();
        $since = now()->subDays(30);
        $latest = SessionLog::where('team_id', $team->id)->whereNotNull('summary')->latest('updated_at')->first();
        $goals = $team->goals()->get();

        $talk = WorkspaceFeedback::with('author:id,name')->where('team_id', $team->id)->whereNotNull('team_goal_id')->oldest('id')->get()->groupBy('team_goal_id');

        return Inertia::render('workspace/overview', $this->frame($team, $user, $mentorship) + app(PlanController::class)->glance($team) + [
            'readiness' => $venture !== null ? ['venture' => $venture->name, 'slug' => $venture->slug, 'score' => ReadinessScore::for($venture, $venture->pitch)['score']] : null,
            'nextMeeting' => ($next = Meeting::where('team_id', $team->id)->where('status', 'scheduled')->where('starts_at', '>=', now())->orderBy('starts_at')->first()) !== null ? $this->meeting($next) : null,
            'engagement' => [
                'sessions' => Meeting::where('team_id', $team->id)->where('status', 'completed')->where('starts_at', '>=', $since)->count(),
                'answered' => TeamQuestion::where('team_id', $team->id)->where('answered_at', '>=', $since)->count(),
                'updates' => WeeklyUpdate::where('team_id', $team->id)->where('week_of', '>=', $since->toDateString())->count(),
                'waiting' => TeamQuestion::where('team_id', $team->id)->whereNull('answered_at')->count(),
            ],
            'latestSummary' => $latest !== null ? ['text' => $latest->summary, 'date' => $latest->updated_at?->format('j M Y')] : null,
            'goals' => $goals->map(fn (TeamGoal $g): array => [
                'id' => $g->id, 'title' => $g->title, 'progress' => $g->progress(), 'status' => $g->status(), 'light' => $g->light(),
                // S53 The talk about this goal: both sides comment, ask and answer in one thread.
                'discussion' => ($talk->get($g->id) ?? collect())->map(fn (WorkspaceFeedback $f): array => [
                    'id' => $f->id, 'author' => $f->author->name, 'mine' => $f->author_id === $user->id, 'mentor' => Workspace::isMentor($f->author, $team),
                    'body' => $f->body, 'at' => $f->created_at->diffForHumans(), 'file' => null,
                ])->values(),
                'projection' => $g->projection(), 'due' => $g->due_on?->toDateString(),
                'suggestion' => Workspace::isMentor($user, $team) ? AiInteraction::where('subject_type', $g->getMorphClass())->where('subject_id', $g->id)
                    ->where('purpose', 'goal_suggestion')->where('status', AiInteraction::DRAFT)->latest('id')->first()?->only(['id', 'output']) : null,
            ]),
            'actions' => $this->openActions($team),
        ]);
    }

    public function meetings(Request $request, Team $team): Response
    {
        $user = $this->viewer($request, $team);
        $mentorship = $this->mentorship($team);
        $profile = MentorProfile::where('user_id', $mentorship->mentor_id)->first();
        // S53 Minutes 28 Dec: the whole history, not only the last 50, so completed and cancelled sessions can always be found.
        $meetings = Meeting::with('log', 'canceller:id,name')->where('team_id', $team->id)->orderByDesc('starts_at')->limit(500)->get();

        return Inertia::render('workspace/meetings', $this->frame($team, $user, $mentorship) + [
            // QA GE-002 Upcoming means still to come; a past session not yet marked done sits with the past ones, waiting for notes.
            'upcoming' => $meetings->filter(fn (Meeting $m): bool => $m->status === 'scheduled' && $m->starts_at->copy()->addMinutes($m->minutes)->isFuture())
                ->sortBy('starts_at')->values()->map(fn (Meeting $m): array => $this->meeting($m)),
            'past' => $meetings->reject(fn (Meeting $m): bool => $m->status === 'scheduled' && $m->starts_at->copy()->addMinutes($m->minutes)->isFuture())
                ->values()->map(fn (Meeting $m): array => $this->meeting($m)),
            'slots' => $profile !== null ? array_map(fn (Carbon $s): string => $s->toIso8601String(), MeetingSlots::for($profile)) : [],
            'lengths' => Meeting::LENGTHS,
            'agenda' => $this->openActions($team),
            'ownLink' => $profile?->meeting_link !== null,
        ]);
    }

    public function book(Request $request, Team $team, VideoMeetings $video): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $mentorship = $this->mentorship($team);
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'minutes' => ['required', 'integer', Rule::in(Meeting::LENGTHS)],
            'agenda' => ['nullable', 'string', 'max:1000'],
        ]);
        $profile = MentorProfile::where('user_id', $mentorship->mentor_id)->firstOrFail();
        $start = Carbon::parse($data['starts_at'])->setTimezone((string) config('app.timezone'));
        if (! MeetingSlots::isAvailable($profile, $start)) {
            return back()->withErrors(['starts_at' => 'That time is no longer free. Choose another.']);
        }

        $own = $profile->meeting_link;
        $meeting = Meeting::create([
            'team_id' => $team->id, 'mentorship_id' => $mentorship->id, 'booked_by' => $user->id, 'starts_at' => $start, 'minutes' => $data['minutes'],
            'agenda' => $data['agenda'] ?? null,
            'join_url' => $own ?? $video->create($team->name.' mentoring', $start, (int) $data['minutes'])->joinUrl,
            'provider' => $own !== null ? 'own' : 'generated',
        ]);

        $when = $start->copy()->setTimezone(MeetingSlots::TIMEZONE)->format('D j M, H:i');
        foreach ($this->people($team, $mentorship)->reject(fn (User $p): bool => $p->is($user)) as $person) {
            app(Notifier::class)->send($person, Category::Mentoring, 'Session booked: '.$when, $team->name.' with '.$mentorship->mentor->name.'.', '/teams/'.$team->slug.'/workspace/meetings', 'Open');
        }

        return back()->with('status', 'meeting-booked')->with('meeting', $meeting->id);
    }

    public function cancel(Request $request, Team $team, Meeting $meeting): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->owned($team, $meeting);
        abort_unless($meeting->status === 'scheduled', 422);
        $reason = trim((string) $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason']);
        $meeting->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancel_reason' => $reason !== '' ? $reason : null]);
        foreach ($this->people($team, $meeting->mentorship)->reject(fn (User $p): bool => $p->is($user)) as $person) {
            app(Notifier::class)->send($person, Category::Mentoring, 'Session cancelled', $user->name.' cancelled the session on '.$meeting->starts_at->copy()->setTimezone(MeetingSlots::TIMEZONE)->format('D j M, H:i').'.'
                .($reason !== '' ? ' Reason: '.$reason : ''), '/teams/'.$team->slug.'/workspace/meetings', 'Book another', urgent: true);
        }

        return back()->with('status', 'Session cancelled. Everyone was told.');
    }

    public function session(Request $request, Team $team, Meeting $meeting): Response
    {
        $user = $this->viewer($request, $team);
        $this->owned($team, $meeting);
        $isMentor = Workspace::isMentor($user, $team);

        return Inertia::render('workspace/session', $this->frame($team, $user, $this->mentorship($team)) + [
            'meeting' => $this->meeting($meeting),
            'log' => ['notes' => $isMentor ? $meeting->log?->notes : null, 'summary' => $meeting->log?->summary],
            'agenda' => $this->openActions($team),
            'actions' => $meeting->actions()->with('owner:id,name')->get()->map(fn (SessionAction $a): array => $this->action($a)),
            'draft' => $isMentor ? AiInteraction::where('subject_type', $meeting->getMorphClass())->where('subject_id', $meeting->id)
                ->where('purpose', 'session_summary')->where('status', AiInteraction::DRAFT)->latest('id')->first()?->only(['id', 'output']) : null,
        ]);
    }

    public function saveLog(Request $request, Team $team, Meeting $meeting): RedirectResponse
    {
        $this->mentorOnly($request, $team);
        $this->owned($team, $meeting);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:10000'], 'summary' => ['nullable', 'string', 'max:5000'], 'completed' => ['boolean']]);
        $this->log($meeting)->update(['notes' => $data['notes'] ?? null, 'summary' => $data['summary'] ?? null]);
        if ($request->boolean('completed') && $meeting->status === 'scheduled') {
            $meeting->update(['status' => 'completed']);
        }

        return back()->with('status', 'log-saved');
    }

    /** AI first draft of the summary from the mentor's notes. Nothing is shared until the mentor confirms it. */
    public function draftSummary(Request $request, Team $team, Meeting $meeting, AiAssistant $ai): RedirectResponse
    {
        $mentor = $this->mentorOnly($request, $team);
        $this->owned($team, $meeting);
        $notes = (string) $this->log($meeting)->notes;
        if (Str::length(trim($notes)) < 40) {
            return back()->withErrors(['notes' => 'Write at least a few lines of notes first, and save them.']);
        }
        $ai->draft('session_summary', AiPrompts::get('session_summary'), $notes, $mentor, $meeting);

        return back();
    }

    public function decideDraft(Request $request, Team $team, Meeting $meeting, AiInteraction $interaction, AiAssistant $ai): RedirectResponse
    {
        $mentor = $this->mentorOnly($request, $team);
        abort_unless($interaction->subject_type === $meeting->getMorphClass() && $interaction->subject_id === $meeting->id && $interaction->purpose === 'session_summary', 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'discard'])], 'text' => ['required_if:decision,accept', 'nullable', 'string', 'max:5000']]);

        if ($data['decision'] === 'discard') {
            $ai->discard($interaction, $mentor);
        } else {
            $approved = $ai->approve($interaction, $mentor, $data['text'] !== $interaction->output ? $data['text'] : null);
            $this->log($meeting)->update(['summary' => $approved->final_output]);
        }

        return back();
    }

    public const SUGGEST_PROMPT = 'You help a volunteer mentor support a South African student founder team. A team goal is behind. '
        .'Suggest three practical next steps the team could take in the next two weeks to get back on track, in plain English, under 120 words. '
        .'Use only the facts given. The mentor will edit this before the team sees it.';

    /** S5-B1 AI suggestion of next steps for a goal that is behind; the mentor edits it before sharing. */
    public function suggest(Request $request, Team $team, TeamGoal $goal, AiAssistant $ai): RedirectResponse
    {
        $mentor = $this->mentorOnly($request, $team);
        abort_unless($goal->team_id === $team->id, 404);
        $projection = $goal->projection();
        $input = 'Team: '.$team->name.' (stage: '.($team->stage ?? 'not set').")\nGoal: ".$goal->title.' ('.$goal->metric.")\nTarget: ".$goal->target.', now: '.$goal->current
            .', due: '.($goal->due_on?->toDateString() ?? 'no date').', status: '.$goal->status()
            .($projection !== null ? ', projected at due date: '.$projection['projected'] : '');
        $ai->draft('goal_suggestion', AiPrompts::get('goal_suggestion'), $input, $mentor, $goal);

        return back();
    }

    public function shareSuggestion(Request $request, Team $team, TeamGoal $goal, AiInteraction $interaction, AiAssistant $ai): RedirectResponse
    {
        $mentor = $this->mentorOnly($request, $team);
        abort_unless($goal->team_id === $team->id && $interaction->subject_type === $goal->getMorphClass() && $interaction->subject_id === $goal->id, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['share', 'discard'])], 'text' => ['required_if:decision,share', 'nullable', 'string', 'max:3000']]);
        if ($data['decision'] === 'discard') {
            $ai->discard($interaction, $mentor);

            return back();
        }
        $approved = $ai->approve($interaction, $mentor, $data['text'] !== $interaction->output ? $data['text'] : null);
        WorkspaceFeedback::create(['team_id' => $team->id, 'author_id' => $mentor->id, 'team_goal_id' => $goal->id, 'body' => (string) $approved->final_output]);
        foreach ($team->members as $member) {
            app(Notifier::class)->send($member, Category::Mentoring, 'Next steps for "'.$goal->title.'"', $mentor->name.' shared suggestions.', '/teams/'.$team->slug.'/workspace/files', 'Read');
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function frame(Team $team, User $user, Mentorship $mentorship): array
    {
        return [
            'team' => ['slug' => $team->slug, 'name' => $team->name, 'stage' => $team->stage],
            'mentor' => ['id' => $mentorship->mentor_id, 'name' => $mentorship->mentor->name],
            'role' => Workspace::isMentor($user, $team) ? 'mentor' : ($team->isMember($user) ? 'member' : 'staff'),
            'members' => $team->members()->get(['users.id', 'name'])->map(fn (User $m): array => ['id' => $m->id, 'name' => $m->name]),
            'counts' => Workspace::counts($team, $user),
        ];
    }

    /** @return array<string, mixed> */
    private function meeting(Meeting $m): array
    {
        $local = $m->starts_at->copy()->setTimezone(MeetingSlots::TIMEZONE);

        return [
            'id' => $m->id, 'startsAt' => $m->starts_at->toIso8601String(), 'label' => $local->format('D j M Y, H:i'), 'minutes' => $m->minutes,
            'joinUrl' => $m->join_url, 'provider' => $m->provider, 'agenda' => $m->agenda, 'status' => $m->status,
            'hasLog' => $m->relationLoaded('log') ? $m->log?->summary !== null : null,
            'calendar' => $m->status === 'scheduled' ? CalendarLinks::for($m) : null,
        ] + self::history($m);
    }

    /**
     * S53 What the session history shows: the outcome, and for a cancelled session who cancelled, when and why.
     *
     * @return array{outcome: string, cancelledBy: string|null, cancelledAt: string|null, cancelReason: string|null}
     */
    public static function history(Meeting $m): array
    {
        return [
            'outcome' => $m->outcome(),
            'cancelledBy' => $m->status === 'cancelled' ? ($m->canceller->name ?? null) : null,
            'cancelledAt' => $m->cancelled_at?->copy()->setTimezone(MeetingSlots::TIMEZONE)->format('j M Y, H:i'),
            'cancelReason' => $m->cancel_reason,
        ];
    }

    /** S46 The session as an .ics file, for phone and desktop calendars. */
    public function calendar(Request $request, Team $team, Meeting $meeting): \Illuminate\Http\Response
    {
        $this->viewer($request, $team);
        $this->owned($team, $meeting);

        return response(CalendarLinks::ics($meeting->load('team')), 200, ['Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="mentoring-session-'.$meeting->id.'.ics"']);
    }

    /** @return list<array<string, mixed>> */
    private function openActions(Team $team): array
    {
        return SessionAction::with('owner:id,name')->where('team_id', $team->id)->whereNull('done_at')->orderByRaw('due_on is null')->orderBy('due_on')->get()
            ->map(fn (SessionAction $a): array => $this->action($a))->values()->all();
    }

    /** @return array<string, mixed> */
    private function action(SessionAction $a): array
    {
        return [
            'id' => $a->id, 'title' => $a->title, 'owner' => $a->owner?->name, 'dueOn' => $a->due_on?->toDateString(),
            'done' => $a->done_at !== null, 'overdue' => $a->done_at === null && $a->due_on !== null && $a->due_on->isPast(),
        ];
    }

    private function log(Meeting $meeting): SessionLog
    {
        return SessionLog::firstOrCreate(['meeting_id' => $meeting->id], ['team_id' => $meeting->team_id, 'mentor_id' => $meeting->mentorship->mentor_id]);
    }

    /** @return Collection<int, User> */
    private function people(Team $team, Mentorship $mentorship): Collection
    {
        return $team->members()->get()->push($mentorship->mentor)->unique('id')->values();
    }

    private function mentorship(Team $team): Mentorship
    {
        $mentorship = Workspace::mentorship($team);
        abort_if($mentorship === null, 404);

        return $mentorship;
    }

    private function owned(Team $team, Meeting $meeting): void
    {
        abort_unless($meeting->team_id === $team->id, 404);
    }

    private function viewer(Request $request, Team $team): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Workspace::canView($user, $team), 403);

        return $user;
    }

    private function participant(Request $request, Team $team): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Workspace::canTakePart($user, $team), 403);

        return $user;
    }

    private function mentorOnly(Request $request, Team $team): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Workspace::isMentor($user, $team), 403);

        return $user;
    }
}
