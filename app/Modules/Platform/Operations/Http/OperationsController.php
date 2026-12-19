<?php

namespace App\Modules\Platform\Operations\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Ai\DashboardCopilot;
use App\Modules\Platform\Models\AuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Platform\Operations\Moderation;
use App\Modules\Platform\Operations\ModuleSwitches;
use App\Modules\Platform\Operations\OperationsOverview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** S7-A The operations dashboard, the moderation queue, module switches and the audit log. */
class OperationsController extends Controller
{
    public function dashboard(Request $request): Response
    {
        Gate::authorize('staff');
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('admin/operations', OperationsOverview::build() + ['briefing' => DashboardCopilot::state($user, 'staff')]);
    }

    /** Anyone signed in can report content. One open report per person per item. */
    public function report(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Moderation::TYPES))], 'id' => ['required', 'integer'],
            'reason' => ['required', Rule::in(array_keys(ContentReport::REASONS))], 'details' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_if(Moderation::find($data['type'], (int) $data['id']) === null, 404);
        ContentReport::firstOrCreate(
            ['content_type' => $data['type'], 'content_id' => (int) $data['id'], 'reporter_id' => $user->id, 'status' => 'open'],
            ['reason' => $data['reason'], 'details' => $data['details'] ?? null],
        );

        return back()->with('status', 'content-reported');
    }

    public function moderation(Request $request): Response
    {
        Gate::authorize('staff');
        $status = in_array($request->query('status'), ['open', 'dismissed', 'removed'], true) ? (string) $request->query('status') : 'open';

        return Inertia::render('admin/moderation', [
            'status' => $status,
            'reports' => ContentReport::with('reporter:id,name')->where('status', $status)->oldest()->limit(100)->get()->map(function (ContentReport $r) use ($request): array {
                $content = Moderation::find($r->content_type, $r->content_id);

                return [
                    'id' => $r->id, 'type' => Moderation::TYPES[$r->content_type]['label'] ?? $r->content_type, 'summary' => Moderation::summary($r->content_type, $content),
                    'reason' => ContentReport::REASONS[$r->reason] ?? $r->reason, 'details' => $r->details, 'reporter' => $r->reporter?->name,
                    'at' => $r->created_at?->format('j M H:i'), 'overdue' => $r->status === 'open' && $r->created_at?->lt(now()->subHours(ContentReport::TARGET_HOURS)),
                    'reports' => ContentReport::where('content_type', $r->content_type)->where('content_id', $r->content_id)->count(), 'note' => $r->decision_note,
                    // QA GE-013 Open the content and see who posted it before deciding.
                    'url' => Moderation::url($r->content_type, $content),
                    'posters' => $content === null ? [] : array_map(fn (User $u): array => ['name' => $u->name, 'href' => $request->user()?->hasRole('admin') ? '/admin/users/'.$u->id : null],
                        Moderation::owners($r->content_type, $content)),
                ];
            }),
            'targetHours' => ContentReport::TARGET_HOURS,
        ]);
    }

    public function decide(Request $request, ContentReport $report): RedirectResponse
    {
        Gate::authorize('staff');
        abort_unless($report->status === 'open', 422);
        /** @var User $staff */
        $staff = $request->user();
        $data = $request->validate(['decision' => ['required', Rule::in(['dismiss', 'remove'])], 'note' => ['required_if:decision,remove', 'nullable', 'string', 'max:500']],
            ['note.required_if' => 'Say why it was removed; the owner is told.']);
        $content = Moderation::find($report->content_type, $report->content_id);
        $removed = $data['decision'] === 'remove';

        if ($removed && $content !== null) {
            $owners = Moderation::owners($report->content_type, $content);
            Moderation::remove($report->content_type, $content);
            foreach ($owners as $owner) {
                app(Notifier::class)->send($owner, Category::Account, 'We removed your '.strtolower(Moderation::TYPES[$report->content_type]['label']),
                    (string) $data['note'], '/support', 'Ask us about it');
            }
        }
        // Every open report about the same item is settled together.
        ContentReport::where('content_type', $report->content_type)->where('content_id', $report->content_id)->where('status', 'open')
            ->update(['status' => $removed ? 'removed' : 'dismissed', 'handled_by' => $staff->id, 'handled_at' => now(), 'decision_note' => $data['note'] ?? null]);
        app(RecordAuditEvent::class)->handle('moderation.'.($removed ? 'removed' : 'dismissed'), null, [], ['type' => $report->content_type, 'id' => $report->content_id]);

        return back();
    }

    /** Module switches and the audit log (S7-A2). */
    public function modules(Request $request): Response
    {
        Gate::authorize('admin');
        $filters = $request->validate(['action' => ['nullable', 'string', 'max:60'], 'actor' => ['nullable', 'string', 'max:120'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return Inertia::render('admin/modules', [
            'modules' => collect(ModuleSwitches::MODULES)->map(fn (array $m, string $k): array => ['key' => $k, 'label' => $m['label'], 'on' => ModuleSwitches::enabled($k)])->values(),
            'audit' => $this->auditQuery($filters)->with('actor:id,name')->latest('id')->paginate(50)->withQueryString()->through(fn (AuditEvent $e): array => [
                'id' => $e->id, 'action' => $e->action, 'actor' => $e->actor->name ?? 'System', 'subject' => $e->subject_type === null ? null : class_basename($e->subject_type).' #'.$e->subject_id,
                'at' => $e->created_at->setTimezone((string) config('app.timezone'))->format('j M Y H:i'), 'ip' => $e->ip_address,
                'changes' => json_encode(['before' => $e->before, 'after' => $e->after]) ?: '',
            ]),
            'filters' => (object) array_filter($filters, fn ($v): bool => filled($v)),
        ]);
    }

    public function updateModules(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $rules = [];
        foreach (array_keys(ModuleSwitches::MODULES) as $key) {
            $rules[$key] = ['required', 'boolean'];
        }
        $data = array_map(fn ($v): bool => (bool) $v, $request->validate($rules));
        $before = ModuleSwitches::all();
        SiteSettings::set('modules', $data);
        app(RecordAuditEvent::class)->handle('settings.modules_changed', null, $before, $data);

        return back()->with('status', 'modules-saved');
    }

    /** CSV of the filtered audit log. */
    public function exportAudit(Request $request): StreamedResponse
    {
        Gate::authorize('admin');
        $filters = $request->validate(['action' => ['nullable', 'string', 'max:60'], 'actor' => ['nullable', 'string', 'max:120'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        app(RecordAuditEvent::class)->handle('audit.exported', null, [], $filters);
        $query = $this->auditQuery($filters)->with('actor:id,name')->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['id', 'time', 'action', 'actor', 'subject', 'ip', 'before', 'after']);
            $query->chunk(500, function ($events) use ($out): void {
                foreach ($events as $e) {
                    fputcsv($out, [$e->id, $e->created_at->toIso8601String(), $e->action, $e->actor->name ?? 'System',
                        $e->subject_type === null ? '' : class_basename($e->subject_type).' #'.$e->subject_id, $e->ip_address, json_encode($e->before), json_encode($e->after)]);
                }
            });
            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AuditEvent>
     */
    private function auditQuery(array $filters): Builder
    {
        return AuditEvent::query()
            ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', str_replace(['%', '_'], ['\%', '\_'], (string) $a).'%'))
            ->when($filters['actor'] ?? null, fn ($q, $n) => $q->whereHas('actor', fn ($u) => $u->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $n).'%')))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse((string) $d)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse((string) $d)->endOfDay()));
    }
}
