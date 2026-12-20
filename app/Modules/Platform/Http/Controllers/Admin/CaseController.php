<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Governance\PopiaRequests;
use App\Modules\Platform\Models\CaseNote;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PT-07 One queue for safeguarding cases, disputes and POPIA requests.
 * Safeguarding always comes first (under-18 cases first), then the earliest due.
 */
class CaseController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        $filters = $request->validate(['kind' => ['nullable', Rule::in(array_keys(SafeguardingCase::KINDS))], 'mine' => ['nullable', 'boolean'], 'closed' => ['nullable', 'boolean']]);
        $staff = $this->user($request);

        $cases = SafeguardingCase::with(['reporter:id,name', 'assignee:id,name', 'message.user:id,name'])
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($request->boolean('mine'), fn ($q) => $q->where('assigned_to', $staff->id))
            ->when($request->boolean('closed'), fn ($q) => $q->whereNotIn('status', SafeguardingCase::ACTIVE), fn ($q) => $q->whereIn('status', SafeguardingCase::ACTIVE))
            ->orderByRaw("case kind when 'safeguarding' then 0 else 1 end")->orderByDesc('involves_minor')->orderBy('due_at')
            ->limit(200)->get();

        return Inertia::render('admin/cases/index', [
            'cases' => $cases->map(fn (SafeguardingCase $c): array => $this->row($c)),
            'filters' => ['kind' => $filters['kind'] ?? null, 'mine' => $request->boolean('mine'), 'closed' => $request->boolean('closed')],
            'kinds' => SafeguardingCase::KINDS,
            'counts' => collect(SafeguardingCase::KINDS)->map(fn ($label, $kind) => SafeguardingCase::where('kind', $kind)->whereIn('status', SafeguardingCase::ACTIVE)->count()),
            'overdue' => SafeguardingCase::whereIn('status', SafeguardingCase::ACTIVE)->where('due_at', '<', now())->count(),
        ]);
    }

    public function show(SafeguardingCase $case): Response
    {
        Gate::authorize('staff');
        $case->load(['reporter:id,name,email', 'otherParty:id,name', 'assignee:id,name', 'message.user:id,name', 'notes.user:id,name']);

        return Inertia::render('admin/cases/show', [
            'case' => $this->row($case) + [
                'reporterEmail' => $case->reporter?->email, 'otherParty' => $case->otherParty?->name, 'resolution' => $case->resolution,
                'notes' => $case->notes->map(fn (CaseNote $n): array => ['id' => $n->id, 'kind' => $n->kind, 'body' => $n->body, 'by' => $n->user?->name, 'at' => $n->created_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i')]),
            ],
        ]);
    }

    public function assign(Request $request, SafeguardingCase $case): RedirectResponse
    {
        Gate::authorize('staff');
        $staff = $this->user($request);
        $case->update(['assigned_to' => $staff->id, 'status' => $case->status === 'open' ? 'in_progress' : $case->status]);
        $this->addNote($case, $staff, 'assigned', $staff->name.' took this case.');

        return back();
    }

    public function note(Request $request, SafeguardingCase $case): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->addNote($case, $this->user($request), 'note', $data['body']);

        return back();
    }

    public function escalate(Request $request, SafeguardingCase $case): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $staff = $this->user($request);
        $case->update(['status' => 'escalated', 'escalated_at' => now()]);
        $this->addNote($case, $staff, 'escalated', $data['body']);
        app(RecordAuditEvent::class)->handle('case.escalated', $case);
        foreach (User::role('admin')->where('users.id', '!=', $staff->id)->get() as $admin) {
            app(Notifier::class)->send($admin, $case->kind === 'safeguarding' ? Category::Safeguarding : Category::Account, 'Escalated case #'.$case->id, $data['body'], '/admin/cases/'.$case->id, 'Open case', urgent: true);
        }

        return back();
    }

    /** Resolve or dismiss. Resolving a POPIA request carries it out. */
    public function close(Request $request, SafeguardingCase $case, PopiaRequests $popia): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['outcome' => ['required', Rule::in(['resolved', 'dismissed'])], 'resolution' => ['required', 'string', 'max:2000']]);
        abort_unless(in_array($case->status, SafeguardingCase::ACTIVE, true), 422);
        $staff = $this->user($request);

        if ($case->kind === 'popia' && $data['outcome'] === 'resolved' && $case->reporter !== null) {
            if ($case->reason === 'access') {
                $case->export_path = $popia->export($case->reporter);
            } elseif ($case->reason === 'deletion') {
                if ($case->reporter->is($staff)) {
                    return back()->withErrors(['resolution' => 'Another staff member must handle your own deletion request.']);
                }
                $popia->anonymise($case->reporter);
            }
        }

        $case->fill(['status' => $data['outcome'], 'resolution' => $data['resolution'], 'handled_by' => $staff->id, 'resolved_at' => now()])->save();
        $this->addNote($case, $staff, $data['outcome'], $data['resolution']);
        app(RecordAuditEvent::class)->handle('case.'.$data['outcome'], $case, [], ['kind' => $case->kind]);

        if ($case->reporter !== null && $case->kind !== 'safeguarding' && ! ($case->kind === 'popia' && $case->reason === 'deletion')) {
            app(Notifier::class)->send($case->reporter, Category::Account, 'Update on your '.strtolower(SafeguardingCase::KINDS[$case->kind]).' #'.$case->id, $data['resolution'], '/support', 'View');
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function row(SafeguardingCase $c): array
    {
        return [
            'id' => $c->id, 'kind' => $c->kind, 'kindLabel' => SafeguardingCase::KINDS[$c->kind] ?? $c->kind, 'source' => $c->source,
            'reason' => $c->reasonLabel(), 'subject' => $c->subject, 'details' => $c->details, 'status' => $c->status,
            'involvesMinor' => $c->involves_minor, 'reporter' => $c->reporter?->name, 'assignee' => $c->assignee?->name,
            'author' => $c->message?->user->name, 'message' => $c->message?->body, 'conversationId' => $c->conversation_id,
            'waiting' => $c->created_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
            'due' => $c->due_at?->diffForHumans(), 'overdue' => $c->isOverdue(), 'escalated' => $c->escalated_at !== null,
        ];
    }

    private function addNote(SafeguardingCase $case, User $staff, string $kind, string $body): void
    {
        CaseNote::create(['case_id' => $case->id, 'user_id' => $staff->id, 'kind' => $kind, 'body' => $body]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
