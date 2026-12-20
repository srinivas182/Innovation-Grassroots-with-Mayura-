<?php

namespace App\Modules\Platform\Launch\Http;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Launch\Health;
use App\Modules\Platform\Launch\Models\StatusIncident;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S11.3 The health check for uptime monitors, the public status page and the incidents staff post. */
class StatusController extends Controller
{
    /** 200 when up (ok or degraded), 503 when down. Details only with the health token. */
    public function health(Request $request): JsonResponse
    {
        $checks = Health::checks();
        $status = Health::status($checks);
        $token = (string) config('launch.health_token');
        $detailed = $token !== '' && hash_equals($token, (string) $request->query('token', $request->header('X-Health-Token', '')));

        return response()->json(['status' => $status, ...($detailed ? ['checks' => $checks] : [])], $status === 'down' ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }

    public function page(): Response
    {
        $status = Health::status(Health::checks());
        $open = StatusIncident::whereNull('resolved_at')->latest('started_at')->get();

        return Inertia::render('public/status', [
            // QA WEB-002 The banner follows what visitors can see (the website and posted incidents), so it never contradicts
            // the list below. Internal checks (backups, scheduler) are for staff on /admin/status.
            'overall' => $status === 'down' ? 'outage' : ($open->whereIn('impact', ['major', 'outage'])->isNotEmpty() ? 'major' : ($open->isNotEmpty() ? 'minor' : 'ok')),
            'components' => collect(StatusIncident::COMPONENTS)->map(fn (string $label, string $key): array => [
                'label' => $label,
                'impact' => $key === 'website' && $status === 'down' ? 'outage' : ($open->where('component', $key)->sortByDesc(fn (StatusIncident $i): int => array_search($i->impact, array_keys(StatusIncident::IMPACTS), true))->value('impact') ?? 'ok'),
            ])->values(),
            'incidents' => StatusIncident::where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', now()->subDays(14)))
                ->latest('started_at')->get()->map(fn (StatusIncident $i): array => $this->present($i)),
            'impacts' => StatusIncident::IMPACTS,
        ]);
    }

    public function admin(): Response
    {
        Gate::authorize('staff');
        $checks = Health::checks();

        return Inertia::render('admin/status', [
            'status' => Health::status($checks),
            'checks' => $checks,
            'incidents' => StatusIncident::latest('started_at')->limit(50)->get()->map(fn (StatusIncident $i): array => ['id' => $i->id, ...$this->present($i)]),
            'components' => StatusIncident::COMPONENTS,
            'impacts' => StatusIncident::IMPACTS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'component' => ['required', Rule::in(array_keys(StatusIncident::COMPONENTS))],
            'impact' => ['required', Rule::in(array_keys(StatusIncident::IMPACTS))],
            'body' => ['required', 'string', 'max:2000'],
        ]);
        $incident = StatusIncident::create([...$data, 'created_by' => $request->user()?->id, 'started_at' => now()]);
        app(RecordAuditEvent::class)->handle('status.incident_opened', $incident, [], $data);

        return back()->with('status', 'incident-posted');
    }

    public function update(Request $request, StatusIncident $incident): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'impact' => ['required', Rule::in(array_keys(StatusIncident::IMPACTS))],
            'resolved' => ['boolean'],
        ]);
        $before = $incident->only(['impact', 'resolved_at']);
        $incident->update(['body' => $data['body'], 'impact' => $data['impact'], 'resolved_at' => ($data['resolved'] ?? false) ? ($incident->resolved_at ?? now()) : null]);
        app(RecordAuditEvent::class)->handle('status.incident_updated', $incident, $before, $incident->only(['impact', 'resolved_at']));

        return back()->with('status', 'incident-updated');
    }

    /** @return array{title: string, component: string, impact: string, body: string, started: string, resolved: string|null} */
    private function present(StatusIncident $i): array
    {
        return [
            'title' => $i->title, 'component' => StatusIncident::COMPONENTS[$i->component] ?? $i->component, 'impact' => $i->impact, 'body' => $i->body,
            'started' => $i->started_at->timezone('Africa/Johannesburg')->format('j M Y, H:i'), 'resolved' => $i->resolved_at?->timezone('Africa/Johannesburg')->format('j M Y, H:i'),
        ];
    }
}
