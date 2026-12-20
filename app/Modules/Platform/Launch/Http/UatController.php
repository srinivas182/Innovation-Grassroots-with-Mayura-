<?php

namespace App\Modules\Platform\Launch\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Launch\Models\UatReport;
use App\Modules\Platform\Launch\Models\UatSignoff;
use App\Modules\Platform\Launch\Models\UatStepResult;
use App\Modules\Platform\Launch\Uat;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Support\Excel\XlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** S11.1 Test scripts for the client's testers, the "Report a problem" button, triage and sign-off. */
class UatController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(Uat::enabled(), 404);
        $user = $this->user($request);
        $mine = UatStepResult::where('user_id', $user->id)->get()->keyBy(fn (UatStepResult $r): string => $r->role.'.'.$r->step);
        $scripts = [];
        foreach (Uat::rolesFor($user) as $role) {
            $script = Uat::scripts()[$role];
            $scripts[] = [
                'role' => $role, 'label' => $script['label'],
                'steps' => array_map(fn (string $key, array $step): array => [
                    'key' => $key, 'text' => $step[0], 'url' => $step[1],
                    'result' => $mine->get($role.'.'.$key)?->result, 'note' => $mine->get($role.'.'.$key)?->note,
                ], array_keys($script['steps']), $script['steps']),
            ];
        }

        return Inertia::render('uat/index', [
            'scripts' => $scripts,
            'reports' => UatReport::where('user_id', $user->id)->latest('id')->limit(50)->get()->map(fn (UatReport $r): array => [
                'id' => $r->id, 'title' => $r->title, 'severity' => UatReport::SEVERITIES[$r->severity], 'status' => UatReport::STATUSES[$r->status],
                'note' => $r->staff_note, 'created' => $r->created_at->format('j M Y'),
            ]),
        ]);
    }

    public function step(Request $request, string $role, string $step): RedirectResponse
    {
        abort_unless(Uat::enabled(), 404);
        $user = $this->user($request);
        abort_unless(in_array($role, Uat::rolesFor($user), true) && isset(Uat::scripts()[$role]['steps'][$step]), 404);
        $data = $request->validate([
            'result' => ['required', Rule::in(['pass', 'fail'])],
            'note' => ['required_if:result,fail', 'nullable', 'string', 'max:1000'],
        ], ['note.required_if' => 'Say what went wrong so the team can fix it.']);

        UatStepResult::updateOrCreate(['user_id' => $user->id, 'role' => $role, 'step' => $step], ['result' => $data['result'], 'note' => $data['note'] ?? null]);
        if ($data['result'] === 'fail') {
            // A failed step opens a problem report so nothing is lost between the script and triage.
            $this->open($user, [
                'role' => $role, 'step' => $step, 'page' => Uat::scripts()[$role]['steps'][$step][1],
                'title' => 'Step failed: '.Uat::scripts()[$role]['steps'][$step][0], 'details' => $data['note'], 'severity' => 'major',
                'browser' => substr((string) $request->userAgent(), 0, 300),
            ]);
        }

        return back()->with('status', 'uat-step-saved');
    }

    public function report(Request $request): RedirectResponse
    {
        abort_unless(Uat::enabled(), 404);
        $user = $this->user($request);
        $data = $request->validate([
            'page' => ['required', 'string', 'max:500'],
            'title' => ['required', 'string', 'max:160'],
            'details' => ['nullable', 'string', 'max:5000'],
            'severity' => ['required', Rule::in(array_keys(UatReport::SEVERITIES))],
            'role' => ['nullable', Rule::in(array_keys(Uat::scripts()))],
            'screenshot' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ]);
        $path = $request->hasFile('screenshot') ? $request->file('screenshot')?->store('uat-screenshots', 'local') : null;

        $this->open($user, [
            'role' => $data['role'] ?? $this->defaultRole($user),
            'page' => $data['page'], 'title' => $data['title'], 'details' => $data['details'] ?? null,
            'severity' => $data['severity'], 'browser' => substr((string) $request->userAgent(), 0, 300),
            'screenshot_path' => $path === false ? null : $path,
        ]);

        return back()->with('status', 'uat-reported');
    }

    public function admin(Request $request): Response
    {
        Gate::authorize('staff');
        $filters = $request->validate([
            'role' => ['nullable', Rule::in(array_keys(Uat::scripts()))],
            'status' => ['nullable', Rule::in(array_keys(UatReport::STATUSES))],
        ]);

        return Inertia::render('admin/uat', [
            'enabled' => Uat::enabled(),
            'progress' => Uat::progress(),
            'filters' => $filters,
            'severities' => UatReport::SEVERITIES,
            'statuses' => UatReport::STATUSES,
            'roles' => array_map(fn (array $s): string => $s['label'], Uat::scripts()),
            'reports' => $this->reports($filters)->limit(200)->get()->map(fn (UatReport $r): array => [
                'id' => $r->id, 'title' => $r->title, 'details' => $r->details, 'page' => $r->page, 'role' => $r->role,
                'severity' => $r->severity, 'status' => $r->status, 'note' => $r->staff_note, 'browser' => $r->browser,
                'screenshot' => $r->screenshot_path !== null, 'by' => $r->user->name, 'created' => $r->created_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'),
            ]),
        ]);
    }

    public function update(Request $request, UatReport $report): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'severity' => ['required', Rule::in(array_keys(UatReport::SEVERITIES))],
            'status' => ['required', Rule::in(array_keys(UatReport::STATUSES))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $before = $report->only(['severity', 'status']);
        $resolved = ! in_array($data['status'], UatReport::UNRESOLVED, true);
        $report->update(['severity' => $data['severity'], 'status' => $data['status'], 'staff_note' => $data['note'] ?? null, 'resolved_at' => $resolved ? ($report->resolved_at ?? now()) : null]);
        app(RecordAuditEvent::class)->handle('uat.report_updated', $report, $before, $report->only(['severity', 'status']));
        if ($resolved && $before['status'] !== $data['status']) {
            app(Notifier::class)->send($report->user, Category::Account, 'Problem '.strtolower(UatReport::STATUSES[$data['status']]).': '.$report->title, $data['note'] ?? 'Please test it again.', '/uat', 'Open the test scripts');
        }

        return back()->with('status', 'uat-report-updated');
    }

    public function screenshot(UatReport $report): StreamedResponse
    {
        Gate::authorize('staff');
        abort_if($report->screenshot_path === null, 404);

        return Storage::disk('local')->response($report->screenshot_path);
    }

    public function signOff(Request $request, string $role): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless(isset(Uat::scripts()[$role]), 404);
        $data = $request->validate([
            'signed_by' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! Uat::canSignOff($role)) {
            return back()->withErrors(['signed_by' => 'Every step must pass and no blocker or major problem may be open before this role is signed off.']);
        }
        $signoff = UatSignoff::updateOrCreate(['role' => $role], ['user_id' => $this->user($request)->id, 'signed_by' => $data['signed_by'], 'notes' => $data['notes'] ?? null, 'signed_at' => now()]);
        app(RecordAuditEvent::class)->handle('uat.signed_off', $signoff, [], ['role' => $role, 'signed_by' => $data['signed_by']]);

        return back()->with('status', 'uat-signed-off');
    }

    public function export(): HttpResponse
    {
        Gate::authorize('staff');
        $workbook = (new XlsxWriter)
            ->sheet('Sign-off', ['Role', 'Steps', 'Passed', 'Failed', 'Open problems', 'Open blockers or majors', 'Signed off by', 'Signed on'],
                array_map(fn (array $p): array => [$p['label'], $p['steps'], $p['passed'], $p['failed'], $p['open'], $p['blocking'], $p['signoff']['by'] ?? '', $p['signoff']['at'] ?? ''], Uat::progress()))
            ->sheet('Problems', ['#', 'Role', 'Title', 'Severity', 'Status', 'Page', 'Reported by', 'Reported', 'Staff note'],
                $this->reports([])->get()->map(fn (UatReport $r): array => [$r->id, $r->role ?? '', $r->title, $r->severity, $r->status, $r->page, $r->user->name, $r->created_at->toDateTimeString(), $r->staff_note ?? ''])->all());
        [$bytes, $headers] = $workbook->download('grassroots-uat-'.now()->toDateString().'.xlsx');

        return response($bytes, 200, $headers);
    }

    /**
     * @param  array{role?: string|null, status?: string|null}  $filters
     * @return Builder<UatReport>
     */
    private function reports(array $filters): Builder
    {
        return UatReport::with('user')
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            // Blockers first, then majors, newest first within each.
            ->orderByRaw("case severity when 'blocker' then 0 when 'major' then 1 else 2 end")
            ->latest('id');
    }

    /** @param  array<string, mixed>  $attributes */
    private function open(User $user, array $attributes): UatReport
    {
        $report = UatReport::create(['user_id' => $user->id, ...$attributes]);
        app(RecordAuditEvent::class)->handle('uat.reported', $report, [], ['severity' => $report->severity]);
        if ($report->severity === 'blocker') {
            foreach (User::role(['admin'])->get() as $staff) {
                app(Notifier::class)->send($staff, Category::Account, 'Blocker reported: '.$report->title, $report->page, '/admin/uat', 'Open testing', urgent: true);
            }
        }

        return $report;
    }

    /** The script a report belongs to when the tester does not say: staff, else their active role, else their first role with a script. */
    private function defaultRole(User $user): ?string
    {
        if ($user->can('staff') && isset(Uat::scripts()['staff'])) {
            return 'staff';
        }
        $roles = Uat::rolesFor($user);

        return in_array($user->active_role, $roles, true) ? $user->active_role : ($roles[0] ?? null);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
