<?php

namespace App\Modules\Mentorship\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\SessionAction;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\TeamQuestion;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Mentorship\Models\WorkspaceFeedback;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Actions, ST-14/ME-11 questions and answers, ST-15/ME-12 feedback and files, and weekly updates. */
class TeamworkController extends Controller
{
    /** Workspace files: 10 MB, documents and images. */
    public const MAX_KILOBYTES = 10240;

    public function storeAction(Request $request, Team $team): RedirectResponse
    {
        $this->participant($request, $team);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'owner_id' => ['nullable', 'integer', Rule::in($this->peopleIds($team))],
            'due_on' => ['nullable', 'date'],
            'meeting_id' => ['nullable', Rule::exists('meetings', 'id')->where('team_id', $team->id)],
        ]);
        $team->hasMany(SessionAction::class)->create($data);

        return back();
    }

    public function toggleAction(Request $request, Team $team, SessionAction $action): RedirectResponse
    {
        $this->participant($request, $team);
        abort_unless($action->team_id === $team->id, 404);
        $action->update(['done_at' => $action->done_at === null ? now() : null]);

        return back();
    }

    public function questions(Request $request, Team $team): Response
    {
        $user = $this->viewer($request, $team);

        return Inertia::render('workspace/questions', $this->frame($team, $user) + [
            'questions' => TeamQuestion::with(['asker:id,name', 'answerer:id,name'])->where('team_id', $team->id)->orderByRaw('answered_at is not null')->latest('id')->get()
                ->map(fn (TeamQuestion $q): array => [
                    'id' => $q->id, 'title' => $q->title, 'body' => $q->body, 'asker' => $q->asker->name, 'asked' => $q->created_at->diffForHumans(),
                    'answer' => $q->answer, 'answerer' => $q->answerer?->name, 'answered' => $q->answered_at?->diffForHumans(),
                ]),
        ]);
    }

    public function ask(Request $request, Team $team): RedirectResponse
    {
        $user = $this->participant($request, $team);
        abort_unless($team->isMember($user), 403);
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['nullable', 'string', 'max:3000']]);
        $question = $team->hasMany(TeamQuestion::class)->create($data + ['asked_by' => $user->id]);
        app(Notifier::class)->send($this->mentorship($team)->mentor, Category::Mentoring, $team->name.' asked: '.$question->title, $user->name, '/mentor/questions', 'Answer');

        return back()->with('status', 'Question sent to '.$this->mentorship($team)->mentor->name.'.');
    }

    public function answer(Request $request, Team $team, TeamQuestion $question): RedirectResponse
    {
        $mentor = $this->mentorOnly($request, $team);
        abort_unless($question->team_id === $team->id, 404);
        $data = $request->validate(['answer' => ['required', 'string', 'max:5000']]);
        $question->update(['answer' => $data['answer'], 'answered_by' => $mentor->id, 'answered_at' => now()]);
        app(Notifier::class)->send($question->asker, Category::Mentoring, $mentor->name.' answered: '.$question->title, null, '/teams/'.$team->slug.'/workspace/questions', 'Read');

        return back()->with('status', 'Answer sent to the team.');
    }

    public function files(Request $request, Team $team): Response
    {
        $user = $this->viewer($request, $team);
        $documents = Document::where('documentable_type', $team->getMorphClass())->where('documentable_id', $team->id)->with('uploader:id,name')->latest('id')->get();
        $feedback = WorkspaceFeedback::with('author:id,name')->where('team_id', $team->id)->latest('id')->get();
        $item = fn (WorkspaceFeedback $f): array => ['id' => $f->id, 'body' => $f->body, 'author' => $f->author->name, 'at' => $f->created_at->diffForHumans()];
        $storage = app(DocumentStorage::class);

        return Inertia::render('workspace/files', $this->frame($team, $user) + [
            'files' => $documents->map(fn (Document $d): array => [
                'id' => $d->id, 'name' => $d->original_name, 'size' => $d->size, 'by' => $d->uploader?->name, 'at' => $d->created_at->format('j M Y'),
                'url' => $storage->temporaryLink($d), 'feedback' => $feedback->where('document_id', $d->id)->values()->map($item),
            ]),
            'goals' => $team->goals()->get()->map(fn (TeamGoal $g): array => [
                'id' => $g->id, 'title' => $g->title, 'progress' => $g->progress(), 'status' => $g->status(),
                'feedback' => $feedback->where('team_goal_id', $g->id)->values()->map($item),
            ]),
            'maxKilobytes' => self::MAX_KILOBYTES,
        ]);
    }

    public function upload(Request $request, Team $team, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $request->validate(['file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'mimes:'.implode(',', DocumentStorage::ALLOWED_EXTENSIONS)]]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $storage->store($file, $team, $user);

        return back()->with('status', 'file-uploaded');
    }

    public function feedback(Request $request, Team $team): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
            'document_id' => ['nullable', 'required_without:team_goal_id', Rule::exists('documents', 'id')->where('documentable_type', $team->getMorphClass())->where('documentable_id', $team->id)],
            'team_goal_id' => ['nullable', 'required_without:document_id', Rule::exists('team_goals', 'id')->where('team_id', $team->id)],
        ]);
        $team->hasMany(WorkspaceFeedback::class)->create($data + ['author_id' => $user->id]);
        // S53 Goal talk lives on the overview; the mentor hears about it too, not only team members.
        $onGoal = ($data['team_goal_id'] ?? null) !== null;
        $people = $team->members()->where('users.id', '!=', $user->id)->get();
        $mentor = Workspace::mentorship($team)?->mentor;
        if ($mentor !== null && $mentor->id !== $user->id && ! $people->contains('id', $mentor->id)) {
            $people->push($mentor);
        }
        foreach ($people as $person) {
            app(Notifier::class)->send($person, Category::Mentoring, ($onGoal ? 'New comment on a goal from ' : 'New feedback from ').$user->name, $data['body'],
                '/teams/'.$team->slug.'/workspace'.($onGoal ? '' : '/files'), 'Read');
        }

        return back()->with('status', 'Comment sent.');
    }

    public function updates(Request $request, Team $team): Response
    {
        $user = $this->viewer($request, $team);

        return Inertia::render('workspace/updates', $this->frame($team, $user) + [
            'updates' => WeeklyUpdate::with('author:id,name')->where('team_id', $team->id)->orderByDesc('week_of')->limit(26)->get()->map(fn (WeeklyUpdate $u): array => [
                'id' => $u->id, 'weekOf' => $u->week_of->format('j M Y'), 'wins' => $u->wins, 'blockers' => $u->blockers, 'asks' => $u->asks,
                'author' => $u->author->name, 'confirmed' => $u->confirmed_at !== null, 'mentorNote' => $u->mentor_note,
            ]),
            'thisWeek' => now()->startOfWeek()->format('j M Y'),
            'doneThisWeek' => WeeklyUpdate::where('team_id', $team->id)->whereDate('week_of', now()->startOfWeek()->toDateString())->exists(),
        ]);
    }

    public function storeUpdate(Request $request, Team $team): RedirectResponse
    {
        $user = $this->participant($request, $team);
        abort_unless($team->isMember($user), 403);
        $data = $request->validate(['wins' => ['required', 'string', 'max:2000'], 'blockers' => ['nullable', 'string', 'max:2000'], 'asks' => ['nullable', 'string', 'max:2000']]);
        $week = now()->startOfWeek()->toDateString();
        if (WeeklyUpdate::where('team_id', $team->id)->whereDate('week_of', $week)->exists()) {
            return back()->withErrors(['wins' => 'Your team has already sent this week\'s update.']);
        }
        $team->hasMany(WeeklyUpdate::class)->create($data + ['author_id' => $user->id, 'week_of' => $week]);
        app(Notifier::class)->send($this->mentorship($team)->mentor, Category::Mentoring, 'Weekly update from '.$team->name, $data['wins'], '/teams/'.$team->slug.'/workspace/updates', 'Confirm');

        return back();
    }

    public function confirmUpdate(Request $request, Team $team, WeeklyUpdate $update): RedirectResponse
    {
        $mentor = $this->mentorOnly($request, $team);
        abort_unless($update->team_id === $team->id, 404);
        $data = $request->validate(['mentor_note' => ['nullable', 'string', 'max:2000']]);
        $update->update(['confirmed_by' => $mentor->id, 'confirmed_at' => now(), 'mentor_note' => $data['mentor_note'] ?? null]);

        return back();
    }

    /** @return array<string, mixed> */
    private function frame(Team $team, User $user): array
    {
        $mentorship = $this->mentorship($team);

        return [
            'team' => ['slug' => $team->slug, 'name' => $team->name, 'stage' => $team->stage],
            'mentor' => ['id' => $mentorship->mentor_id, 'name' => $mentorship->mentor->name],
            'role' => Workspace::isMentor($user, $team) ? 'mentor' : ($team->isMember($user) ? 'member' : 'staff'),
            'members' => $team->members()->get(['users.id', 'name'])->map(fn (User $m): array => ['id' => $m->id, 'name' => $m->name]),
            'counts' => Workspace::counts($team, $user),
        ];
    }

    /** @return list<int> */
    private function peopleIds(Team $team): array
    {
        $ids = $team->members()->pluck('users.id')->map(fn ($id): int => (int) $id)->all();
        $mentor = Workspace::mentorship($team)?->mentor_id;

        return array_values(array_filter([...$ids, $mentor]));
    }

    private function mentorship(Team $team): Mentorship
    {
        $mentorship = Workspace::mentorship($team);
        abort_if($mentorship === null, 404);

        return $mentorship;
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
