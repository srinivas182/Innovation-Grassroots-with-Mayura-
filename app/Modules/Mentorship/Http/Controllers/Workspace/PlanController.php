<?php

namespace App\Modules\Mentorship\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\PlanActivity;
use App\Modules\Mentorship\Models\PlanComment;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\PlanTask;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Mentorship\Models\TeamQuestion;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Mentorship\Support\JourneyCertificates;
use App\Modules\Mentorship\Support\TeamPlanBoard;
use App\Modules\Mentorship\Support\TeamPlanTemplates;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S41b The team workspace's Overview at a glance and its Plan: milestones with tasks on a board, timeline or list,
 * a card page with comments and files, the mentor's review, and both sides' signatures.
 */
class PlanController extends Controller
{
    /**
     * The at-a-glance part of the workspace Overview: plan, milestones, tasks, sessions, questions, money and what needs attention.
     *
     * @return array<string, mixed>
     */
    public function glance(Team $team): array
    {
        $milestones = PlanMilestone::with('tasks')->where('team_id', $team->id)->orderBy('position')->orderBy('id')->get();
        $tasks = $milestones->flatMap->tasks;
        $done = Meeting::where('team_id', $team->id)->where('status', 'completed')->get(['starts_at', 'minutes']);
        $months = collect(range(2, 0))->map(fn (int $ago): array => ['label' => now()->subMonthsNoOverflow($ago)->format('M'),
            'hours' => round($done->filter(fn (Meeting $m): bool => $m->starts_at->format('Y-m') === now()->subMonthsNoOverflow($ago)->format('Y-m'))->sum('minutes') / 60, 1)]);
        $money = MoneyRequest::where('team_id', $team->id)->whereNotIn('status', ['declined', 'cancelled'])->get(['status', 'amount']);
        $next = Meeting::where('team_id', $team->id)->where('status', 'scheduled')->where('starts_at', '>=', now())->orderBy('starts_at')->first();
        $plan = TeamPlanBoard::plan($team);
        $late = $tasks->filter(fn (PlanTask $t): bool => $t->late());
        $waitingQuestions = TeamQuestion::where('team_id', $team->id)->whereNull('answered_at')->count();
        $toReview = $milestones->where('status', 'review');

        $attention = [];
        foreach ($late->take(3) as $t) {
            $attention[] = ['tone' => 'red', 'text' => $t->title.' was due '.$t->due_on?->format('j M'), 'who' => $t->owner?->name, 'href' => TeamPlanBoard::url($team, $milestones->firstWhere('id', $t->plan_milestone_id))];
        }
        foreach ($toReview as $m) {
            $attention[] = ['tone' => 'amber', 'text' => $m->title.($m->team_signed_at ? ' waiting for the mentor to sign' : ' ready: sign it as done'), 'who' => null, 'href' => TeamPlanBoard::url($team, $m)];
        }
        if (! $plan->agreed() && $milestones->isNotEmpty()) {
            $attention[] = ['tone' => 'amber', 'text' => 'The plan is not signed by both sides yet', 'who' => null, 'href' => TeamPlanBoard::url($team)];
        }
        if ($waitingQuestions > 0) {
            $attention[] = ['tone' => 'amber', 'text' => $waitingQuestions.' '.($waitingQuestions === 1 ? 'question' : 'questions').' waiting for the mentor', 'who' => null, 'href' => '/teams/'.$team->slug.'/workspace/questions'];
        }

        return [
            'health' => $late->isNotEmpty() || $milestones->contains(fn (PlanMilestone $m): bool => $m->late()) ? ($late->count() > 2 ? 'behind' : 'watch') : 'on_track',
            'plan' => ['progress' => $tasks->isEmpty() ? 0 : (int) round($tasks->whereNotNull('done_at')->count() / $tasks->count() * 100), 'agreed' => $plan->agreed(),
                'goal' => $milestones->firstWhere('status', '!=', 'done')?->done_when],
            'milestones' => ['done' => $milestones->where('status', 'done')->count(), 'total' => $milestones->count(), 'review' => $toReview->count(),
                'rows' => $milestones->take(8)->map(fn (PlanMilestone $m): array => ['title' => $m->title, 'progress' => $m->progress(), 'status' => $m->status])->values()],
            'sessions' => ['count' => $done->count(), 'hours' => round($done->sum('minutes') / 60, 1), 'next' => $next?->starts_at->copy()->setTimezone('Africa/Johannesburg')->format('D j M, H:i'), 'months' => $months],
            'tasks' => ['done' => $tasks->whereNotNull('done_at')->count(), 'total' => $tasks->count(), 'late' => $late->count()],
            'questions' => ['answered' => TeamQuestion::where('team_id', $team->id)->whereNotNull('answered_at')->count(), 'waiting' => $waitingQuestions],
            'money' => ['requested' => (int) $money->sum('amount'), 'approved' => (int) $money->whereIn('status', ['approved', 'paid', 'received', 'problem'])->sum('amount'),
                'received' => (int) $money->where('status', 'received')->sum('amount')],
            'attention' => $attention,
            'activity' => $this->activity($team, 8),
        ];
    }

    public function index(Request $request, Team $team): Response
    {
        $user = $this->viewer($request, $team);
        $this->needsMentor($team);
        $plan = TeamPlanBoard::plan($team);
        $milestones = PlanMilestone::with(['tasks.owner:id,name', 'owner:id,name'])->withCount(['comments', 'comments as files_count' => fn ($q) => $q->whereNotNull('document_id')])
            ->where('team_id', $team->id)->orderBy('position')->orderBy('id')->get();

        return Inertia::render('workspace/plan', $this->frame($team, $user) + [
            'view' => in_array($request->query('view'), ['board', 'timeline', 'list'], true) ? $request->query('view') : 'board',
            'statuses' => PlanMilestone::STATUSES,
            'plan' => $this->planState($plan, $user, $team),
            'milestones' => $milestones->map(fn (PlanMilestone $m): array => $this->card($m))->values(),
            'activity' => $this->activity($team, 12),
            'people' => $this->people($team),
            'templates' => collect(TeamPlanTemplates::TEMPLATES)->map(fn (array $t, string $key): array => ['key' => $key, 'label' => $t['label'], 'description' => $t['description'],
                'milestones' => array_column(TeamPlanTemplates::parse($t['plan']), 'title')])->values(),
            'suggestedTemplate' => array_key_exists((string) $team->stage, TeamPlanTemplates::TEMPLATES) ? $team->stage : 'idea',
            'draft' => $this->draftFor($team),
            'checkIn' => $this->checkIn($team, $user),
        ]);
    }

    /** S41c Start from a ready-made plan for the team's stage. */
    public function template(Request $request, Team $team): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->needsMentor($team);
        $key = $request->validate(['template' => ['required', Rule::in(array_keys(TeamPlanTemplates::TEMPLATES))]])['template'];
        TeamPlanTemplates::apply($team, $user, TeamPlanTemplates::parse(TeamPlanTemplates::TEMPLATES[$key]['plan']), 'the “'.TeamPlanTemplates::TEMPLATES[$key]['label'].'” template');

        return back()->with('status', 'plan-template');
    }

    /** S41c "Draft my plan": the AI writes milestones and tasks from the team's own facts; a person checks them before they go on the plan. */
    public function draft(Request $request, Team $team, AiAssistant $ai): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->needsMentor($team);
        $notes = $request->validate(['notes' => ['nullable', 'string', 'max:1500']])['notes'] ?? '';
        $venture = $team->ventures()->first();
        $input = 'Team: '.$team->name.' (stage: '.($team->stage ?? 'not set').', sector: '.($team->sector ?? 'not set').")\n"
            .($team->description ? 'About: '.$team->description."\n" : '')
            .($venture !== null ? 'Venture: '.$venture->name.' – '.($venture->tagline ?? '')."\n" : '')
            .'Goals: '.$team->goals()->pluck('title')->implode('; ')."\n"
            .'Already on the plan: '.PlanMilestone::where('team_id', $team->id)->pluck('title')->implode('; ')."\n"
            .($notes !== '' ? 'What they want to achieve: '.$notes : '');
        $interaction = $ai->draft('plan_draft', AiPrompts::get('plan_draft'), $input, $user, $team);
        if (TeamPlanTemplates::parse((string) $interaction->output) === []) {
            $ai->discard($interaction, $user);

            return back()->withErrors(['draft' => 'The AI draft could not be used. Start from a template instead, or try again.']);
        }

        return back();
    }

    public function decideDraft(Request $request, Team $team, AiInteraction $interaction, AiAssistant $ai): RedirectResponse
    {
        $user = $this->participant($request, $team);
        abort_unless($interaction->purpose === 'plan_draft' && $interaction->subject_type === $team->getMorphClass() && $interaction->subject_id === $team->id
            && $interaction->status === AiInteraction::DRAFT, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['use', 'discard'])], 'keep' => ['array'], 'keep.*' => ['integer']]);
        if ($data['decision'] === 'discard') {
            $ai->discard($interaction, $user);

            return back();
        }
        $plan = TeamPlanTemplates::parse((string) $interaction->output);
        if (isset($data['keep'])) {
            $plan = array_values(array_intersect_key($plan, array_flip($data['keep'])));
        }
        $ai->approve($interaction, $user);
        TeamPlanTemplates::apply($team, $user, $plan, 'an AI draft they checked');

        return back()->with('status', 'plan-template');
    }

    /** @return array{id: int, milestones: list<array{title: string, doneWhen: string|null, weeks: int, tasks: list<string>}>}|null */
    private function draftFor(Team $team): ?array
    {
        $i = AiInteraction::where('purpose', 'plan_draft')->where('subject_type', $team->getMorphClass())->where('subject_id', $team->id)
            ->where('status', AiInteraction::DRAFT)->latest('id')->first();

        return $i === null ? null : ['id' => $i->id, 'milestones' => TeamPlanTemplates::parse((string) $i->output)];
    }

    /**
     * S41c The weekly check-in sits on the Plan tab: members are asked once a week; the mentor sees the latest one to confirm.
     *
     * @return array<string, mixed>|null
     */
    private function checkIn(Team $team, User $user): ?array
    {
        $latest = WeeklyUpdate::where('team_id', $team->id)->latest('week_of')->first();
        $thisWeek = $latest !== null && $latest->week_of->isSameDay(now()->startOfWeek());
        if ($team->isMember($user)) {
            return $thisWeek ? null : ['ask' => true, 'last' => $latest?->week_of->format('j M')];
        }
        if (Workspace::isMentor($user, $team) && $latest !== null && $latest->confirmed_at === null) {
            return ['ask' => false, 'wins' => $latest->wins, 'week' => $latest->week_of->format('j M')];
        }

        return null;
    }

    public function show(Request $request, Team $team, PlanMilestone $milestone): Response
    {
        $user = $this->viewer($request, $team);
        $this->own($team, $milestone);
        $milestone->load(['tasks.owner:id,name', 'owner:id,name', 'comments.author:id,name', 'comments.document']);
        $storage = app(DocumentStorage::class);

        return Inertia::render('workspace/milestone', $this->frame($team, $user) + [
            'milestone' => $this->card($milestone) + [
                'doneWhen' => $milestone->done_when, 'startsOn' => $milestone->starts_on?->toDateString(), 'reviewNote' => $milestone->review_note,
                'tasks' => $milestone->tasks->map(fn (PlanTask $t): array => ['id' => $t->id, 'title' => $t->title, 'done' => $t->done_at !== null,
                    'owner' => $t->owner?->name, 'ownerId' => $t->owner_id, 'due' => $t->due_on?->toDateString(), 'late' => $t->late()])->values(),
                'thread' => $milestone->comments->map(fn (PlanComment $c): array => ['id' => $c->id, 'author' => $c->author->name, 'mine' => $c->user_id === $user->id,
                    'mentor' => Workspace::isMentor($c->author, $team), 'body' => $c->body, 'at' => $c->created_at->diffForHumans(),
                    'file' => $c->document !== null ? ['name' => $c->document->original_name, 'url' => $storage->temporaryLink($c->document),
                        'image' => str_starts_with((string) $c->document->mime_type, 'image/'), 'audio' => str_starts_with((string) $c->document->mime_type, 'audio/')] : null])->values(),
                'teamSignedBy' => $milestone->team_signed_by !== null ? User::find($milestone->team_signed_by)?->name : null,
            ],
            'side' => TeamPlanBoard::side($user, $team),
            'people' => $this->people($team),
            'statuses' => PlanMilestone::STATUSES,
            'maxKilobytes' => TeamworkController::MAX_KILOBYTES,
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->needsMentor($team);
        $data = $this->validateMilestone($request, $team);
        $m = PlanMilestone::create($data + ['team_id' => $team->id, 'position' => (int) PlanMilestone::where('team_id', $team->id)->max('position') + 1, 'status' => 'todo']);
        TeamPlanBoard::changed($team, $user);
        TeamPlanBoard::log($team, $user, 'added the milestone “'.$m->title.'”', $m);

        return back()->with('status', 'milestone-added');
    }

    public function update(Request $request, Team $team, PlanMilestone $milestone): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->own($team, $milestone);
        if ($request->has('status')) {
            // Moving on the board: To do, Doing and Needs review; Done only through sign-off.
            $status = $request->validate(['status' => ['required', Rule::in(['todo', 'doing', 'review'])]])['status'];
            if ($status === 'review' && TeamPlanBoard::side($user, $team) === 'team') {
                TeamPlanBoard::teamSigns($milestone, $user);
            } elseif ($milestone->status !== 'done' && $milestone->status !== $status) {
                $milestone->update(['status' => $status]);
                TeamPlanBoard::log($team, $user, 'moved “'.$milestone->title.'” to '.PlanMilestone::STATUSES[$status], $milestone);
            }

            return back();
        }
        $milestone->update($this->validateMilestone($request, $team));
        TeamPlanBoard::changed($team, $user);
        TeamPlanBoard::log($team, $user, 'edited “'.$milestone->title.'”', $milestone);

        return back();
    }

    public function destroy(Request $request, Team $team, PlanMilestone $milestone): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->own($team, $milestone);
        abort_if($milestone->status === 'done', 422, 'A signed milestone stays on the record.');
        $title = $milestone->title;
        $milestone->delete();
        TeamPlanBoard::changed($team, $user);
        TeamPlanBoard::log($team, $user, 'removed the milestone “'.$title.'”');

        return to_route('mentorship.workspace.plan', $team);
    }

    public function addTask(Request $request, Team $team, PlanMilestone $milestone): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->own($team, $milestone);
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'owner_id' => ['nullable', Rule::in($this->peopleIds($team))], 'due_on' => ['nullable', 'date']]);
        $milestone->tasks()->create($data + ['position' => (int) $milestone->tasks()->max('position') + 1]);
        if ($milestone->status === 'review' && $milestone->team_signed_at === null) {
            $milestone->update(['status' => 'doing']);
        }
        TeamPlanBoard::log($team, $user, 'added the task “'.$data['title'].'”', $milestone);

        return back();
    }

    public function updateTask(Request $request, Team $team, PlanTask $task): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->own($team, $task->milestone);
        abort_if($task->milestone->status === 'done', 422);
        if ($request->boolean('toggle')) {
            TeamPlanBoard::toggleTask($task, $user);

            return back();
        }
        $task->update($request->validate(['title' => ['sometimes', 'string', 'max:200'], 'owner_id' => ['nullable', Rule::in($this->peopleIds($team))], 'due_on' => ['nullable', 'date']]));

        return back();
    }

    public function destroyTask(Request $request, Team $team, PlanTask $task): RedirectResponse
    {
        $this->participant($request, $team);
        $this->own($team, $task->milestone);
        abort_if($task->milestone->status === 'done', 422);
        $task->delete();

        return back();
    }

    public function comment(Request $request, Team $team, PlanMilestone $milestone, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->own($team, $milestone);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:file', 'string', 'max:3000'],
            'file' => ['nullable', 'file', 'max:'.TeamworkController::MAX_KILOBYTES, 'mimes:'.implode(',', [...DocumentStorage::ALLOWED_EXTENSIONS, 'jpg', 'jpeg', 'png', 'webp', 'm4a', 'mp3', 'ogg', 'webm'])],
        ]);
        $file = $request->file('file');
        $document = $file instanceof UploadedFile ? $storage->store($file, $team, $user) : null;
        $milestone->comments()->create(['user_id' => $user->id, 'body' => $data['body'] ?? null, 'document_id' => $document?->id]);
        TeamPlanBoard::log($team, $user, ($document !== null ? 'added a file to “' : 'commented on “').$milestone->title.'”', $milestone);
        // @Name tells that person; nobody else is notified for an ordinary comment.
        foreach ($this->mentioned((string) ($data['body'] ?? ''), $team, $user) as $person) {
            app(Notifier::class)->send($person, Category::Mentoring, $user->name.' mentioned you on '.$milestone->title, mb_substr((string) $data['body'], 0, 200),
                TeamPlanBoard::url($team, $milestone), 'Open');
        }

        return back();
    }

    public function signMilestone(Request $request, Team $team, PlanMilestone $milestone): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->own($team, $milestone);
        abort_unless(TeamPlanBoard::side($user, $team) === 'team' && $milestone->status !== 'done', 403);
        TeamPlanBoard::teamSigns($milestone, $user);
        if ($milestone->mentor_signed_at !== null) {
            $milestone->update(['status' => 'done']);
            JourneyCertificates::milestoneDone($milestone);

            // Story 27 Dec: every finished step is celebrated where the person is looking.
            return back()->with('status', 'Milestone done: “'.$milestone->title.'”. Well done! Your certificate is on the Record tab.');
        }

        return back()->with('status', 'Signed as done. Your mentor is asked to approve it.');
    }

    public function review(Request $request, Team $team, PlanMilestone $milestone): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $this->own($team, $milestone);
        abort_unless(TeamPlanBoard::side($user, $team) === 'mentor' && in_array($milestone->status, ['doing', 'review'], true), 403);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'changes'])], 'note' => ['nullable', 'required_if:decision,changes', 'string', 'max:2000']],
            ['note.required_if' => 'Say what needs to change.']);
        TeamPlanBoard::review($milestone, $user, $data['decision'] === 'approve', $data['note'] ?? null);
        $milestone->refresh();

        return back()->with('status', match (true) {
            $data['decision'] !== 'approve' => 'Sent back to the team with your note.',
            $milestone->status === 'done' => 'Milestone done: “'.$milestone->title.'”. Well done to the team! Certificates are on the Record tab.',
            default => 'Approved. The team signs it as done next.',
        });
    }

    public function signPlan(Request $request, Team $team): RedirectResponse
    {
        $user = $this->participant($request, $team);
        abort_if(PlanMilestone::where('team_id', $team->id)->doesntExist(), 422, 'Add at least one milestone first.');
        TeamPlanBoard::signPlan($team, $user);

        return back()->with('status', TeamPlanBoard::plan($team)->agreed() ? 'The plan is agreed. Both of you have signed. Time to get going!' : 'Signed. The other side is asked to sign too.');
    }

    /** @return array<string, mixed> */
    private function card(PlanMilestone $m): array
    {
        $tasks = $m->tasks;

        return ['id' => $m->id, 'title' => $m->title, 'status' => $m->status, 'progress' => $m->progress(), 'position' => $m->position,
            'tasksDone' => $tasks->whereNotNull('done_at')->count(), 'tasksTotal' => $tasks->count(),
            'due' => $m->due_on?->toDateString(), 'dueLabel' => $m->due_on?->format('j M'), 'starts' => ($m->starts_on ?? $m->created_at)->toDateString(), 'late' => $m->late(),
            'owner' => $m->owner?->name, 'ownerId' => $m->owner_id, 'comments' => (int) ($m->comments_count ?? 0), 'files' => (int) ($m->files_count ?? 0),
            'teamSigned' => $m->team_signed_at?->format('j M'), 'mentorSigned' => $m->mentor_signed_at?->format('j M'), 'changesAsked' => $m->review_note !== null];
    }

    /** @return array<string, mixed> */
    private function planState(TeamPlan $plan, User $user, Team $team): array
    {
        $side = TeamPlanBoard::side($user, $team);

        return ['agreed' => $plan->agreed(), 'version' => $plan->version, 'teamSigned' => $plan->team_signed_at?->format('j M'), 'mentorSigned' => $plan->mentor_signed_at?->format('j M'),
            'canSign' => ($side === 'team' && $plan->team_signed_at === null) || ($side === 'mentor' && $plan->mentor_signed_at === null), 'side' => $side];
    }

    /** @return list<array{who: string|null, text: string, at: string, mentor: bool}> */
    private function activity(Team $team, int $limit): array
    {
        $mentor = Workspace::mentorship($team)?->mentor_id;

        return PlanActivity::with('user:id,name')->where('team_id', $team->id)->latest('id')->limit($limit)->get()
            ->map(fn (PlanActivity $a): array => ['who' => $a->user?->name, 'text' => $a->text, 'at' => $a->created_at->diffForHumans(), 'mentor' => $a->user_id === $mentor])->values()->all();
    }

    /** @return list<array{id: int, name: string, mentor: bool}> */
    private function people(Team $team): array
    {
        $mentor = Workspace::mentorship($team)?->mentor;
        $list = $team->members()->get(['users.id', 'name'])->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'mentor' => false])->all();
        if ($mentor !== null) {
            $list[] = ['id' => $mentor->id, 'name' => $mentor->name, 'mentor' => true];
        }

        return array_values($list);
    }

    /** @return list<User> */
    private function mentioned(string $body, Team $team, User $author): array
    {
        if (! str_contains($body, '@')) {
            return [];
        }
        $out = [];
        foreach ($this->people($team) as $p) {
            $first = strtok($p['name'], ' ');
            if ($p['id'] !== $author->id && $first !== false && preg_match('/@'.preg_quote($first, '/').'\\b/iu', $body) === 1) {
                $out[] = User::findOrFail($p['id']);
            }
        }

        return $out;
    }

    /** @return list<int> */
    private function peopleIds(Team $team): array
    {
        return array_column($this->people($team), 'id');
    }

    /** @return array<string, mixed> */
    private function validateMilestone(Request $request, Team $team): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'done_when' => ['nullable', 'string', 'max:300'],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'owner_id' => ['nullable', Rule::in($this->peopleIds($team))],
        ]);
    }

    /** @return array<string, mixed> */
    private function frame(Team $team, User $user): array
    {
        return Workspace::frame($team, $user);
    }

    private function needsMentor(Team $team): void
    {
        abort_if(Workspace::mentorship($team) === null, 404);
    }

    private function own(Team $team, PlanMilestone $m): void
    {
        abort_unless($m->team_id === $team->id, 404);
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
}
