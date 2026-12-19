<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Models\VenturePlan;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Mentorship\Models\AdvisorAgreement;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S7-C1 and S7-C2 for founders: monthly updates, the plan after funding, the cap table and exits (FO-13 to FO-15). */
class FounderUpdatesController extends Controller
{
    public function updates(Venture $venture): Response
    {
        Gate::authorize('update', $venture);
        $funded = Updates::fundedOn($venture);
        // QA GE-006 Before funding, updates are voluntary but still kept and shown, so the dashboard and this page agree.
        $period = Updates::currentPeriod();
        $current = VentureUpdate::where('venture_id', $venture->id)->whereDate('period', $period)->first();
        $existing = VenturePlan::where('venture_id', $venture->id)->get()->mapWithKeys(fn (VenturePlan $p): array => [$p->period->format('Y-m').'|'.$p->metric => $p->target]);
        $months = $funded === null ? collect() : collect(range(0, 11))->map(fn (int $i): Carbon => $funded->copy()->startOfMonth()->addMonths($i));

        return Inertia::render('investing/founder-updates', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'funded' => $funded !== null,
            'period' => ['value' => $period->format('Y-m'), 'label' => $period->format('F Y'), 'due' => Updates::due($period)->format('j M Y'),
                'owed' => $funded === null || Updates::owes($venture, $period)],
            'current' => $current === null ? null : $current->only(['revenue', 'customers', 'jobs', 'cash', 'highlights', 'asks']),
            'streak' => Updates::streak($venture),
            'history' => VentureUpdate::where('venture_id', $venture->id)->orderByDesc('period')->limit(12)->get()->map(fn (VentureUpdate $u): array => [
                'period' => $u->period->format('F Y'), 'revenue' => $u->revenue, 'customers' => $u->customers, 'jobs' => $u->jobs, 'cash' => $u->cash,
                'highlights' => $u->highlights, 'asks' => $u->asks, 'onTime' => $u->onTime(),
            ])->values(),
            'plan' => $months->map(fn (Carbon $m): array => [
                'period' => $m->format('Y-m'), 'label' => $m->format('M Y'),
                'revenue' => $existing->get($m->format('Y-m').'|revenue'), 'customers' => $existing->get($m->format('Y-m').'|customers'), 'jobs' => $existing->get($m->format('Y-m').'|jobs'),
            ])->values(),
            'planVsActual' => Updates::planVsActual($venture),
            'metrics' => VentureUpdate::METRICS,
        ]);
    }

    public function store(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $funded = Updates::fundedOn($venture);
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'revenue' => ['required', 'integer', 'min:0'], 'customers' => ['required', 'integer', 'min:0'], 'jobs' => ['required', 'integer', 'min:0'],
            'cash' => ['required', 'integer'], 'highlights' => ['required', 'string', 'min:20', 'max:3000'], 'asks' => ['nullable', 'string', 'max:2000'],
        ]);
        $period = Carbon::parse($data['period'].'-01', 'Africa/Johannesburg')->startOfDay();
        $allowed = $funded === null ? $period->gte(now('Africa/Johannesburg')->startOfMonth()->subMonths(11)) : Updates::owes($venture, $period);
        if ($period->gt(now('Africa/Johannesburg')->startOfMonth()) || ! $allowed) {
            throw ValidationException::withMessages(['period' => 'Choose a month after your round closed, up to this month.']);
        }
        /** @var User $user */
        $user = $request->user();
        $update = VentureUpdate::where('venture_id', $venture->id)->whereDate('period', $period)->first()
            ?? new VentureUpdate(['venture_id' => $venture->id, 'period' => $period->toDateString()]);
        $first = ! $update->exists;
        $update->fill(collect($data)->except('period')->all() + ['submitted_by' => $user->id]);
        if ($first) {
            $update->submitted_at = now();
        }
        $update->save();
        app(RecordAuditEvent::class)->handle($first ? 'venture.update_sent' : 'venture.update_edited', $venture, [], ['period' => $period->format('Y-m')]);

        if ($first) {
            foreach (Updates::watchers($venture) as $person) {
                app(Notifier::class)->send($person, Category::Funding, $venture->name.' sent the '.$period->format('F Y').' update',
                    filled($data['asks'] ?? null) ? 'They are asking for help: '.$data['asks'] : null, '/investor/portfolio/'.$venture->slug, 'Read the update');
            }
        }
        Updates::checkGaps($venture, $period);

        return back()->with('status', 'update-sent');
    }

    public function plan(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $funded = Updates::fundedOn($venture);
        $data = $request->validate([
            'plan' => ['required', 'array', 'max:36'],
            'plan.*.period' => ['required', 'date_format:Y-m'],
            'plan.*.metric' => ['required', Rule::in(array_keys(VentureUpdate::METRICS))],
            'plan.*.target' => ['nullable', 'integer', 'min:0'],
        ]);
        $periods = [];
        foreach ($data['plan'] as $row) {
            $period = $row['period'].'-01';
            if ($row['target'] === null) {
                VenturePlan::where(['venture_id' => $venture->id, 'metric' => $row['metric']])->whereDate('period', $period)->delete();

                continue;
            }
            $plan = VenturePlan::where(['venture_id' => $venture->id, 'metric' => $row['metric']])->whereDate('period', $period)->first()
                ?? new VenturePlan(['venture_id' => $venture->id, 'period' => $period, 'metric' => $row['metric']]);
            if ($plan->exists && $plan->target !== (int) $row['target']) {
                $plan->gap_alerted_at = null;
            }
            $plan->target = (int) $row['target'];
            $plan->save();
            $periods[$period] = true;
        }
        foreach (array_keys($periods) as $period) {
            Updates::checkGaps($venture, Carbon::parse($period));
        }
        app(RecordAuditEvent::class)->handle('venture.plan_saved', $venture, [], ['months' => count($periods)]);

        return back()->with('status', 'plan-saved');
    }

    public function capTable(Venture $venture): Response
    {
        Gate::authorize('update', $venture);

        return Inertia::render('investing/cap-table', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'rounds' => FundingRound::where('venture_id', $venture->id)->latest('closed_at')->get()->map(fn (FundingRound $r): array => [
                'id' => $r->id, 'closedOn' => $r->closed_at->format('j M Y'), 'verified' => $r->status === 'verified', 'raised' => $r->total_raised,
                'pricePerShare' => (float) $r->price_per_share,
                'rows' => array_map(fn (array $row): array => ['name' => $row['name'], 'before' => $row['before'], 'new' => $row['new'], 'total' => $row['total'], 'percent' => round((float) $row['percent'], 2)], $r->cap_table),
            ])->values(),
            'exits' => VentureExit::where('venture_id', $venture->id)->latest('id')->get()->map(fn (VentureExit $e): array => [
                'id' => $e->id, 'kind' => VentureExit::KINDS[$e->kind] ?? $e->kind, 'on' => $e->exit_on->format('j M Y'), 'value' => $e->value, 'status' => $e->status, 'note' => $e->check_note,
            ])->values(),
            'kinds' => VentureExit::KINDS,
            // S19.2 advisory shares agreed with mentors (signed agreements only).
            'advisors' => AdvisorAgreement::with('mentor:id,name')->where('venture_id', $venture->id)->where('status', 'signed')->where('equity_percent', '>', 0)->get()
                ->map(fn (AdvisorAgreement $a): array => ['mentor' => $a->mentor->name, 'percent' => (float) $a->equity_percent, 'months' => $a->term_months])->values(),
            'funded' => Updates::fundedOn($venture) !== null,
        ]);
    }

    public function recordExit(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $funded = Updates::fundedOn($venture);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(VentureExit::KINDS))], 'exit_on' => ['required', 'date', 'before_or_equal:today'],
            'value' => ['nullable', 'integer', 'min:0'], 'details' => ['required', 'string', 'min:20', 'max:3000'],
        ]);
        if (VentureExit::where('venture_id', $venture->id)->whereIn('status', ['pending', 'checked'])->exists()) {
            throw ValidationException::withMessages(['kind' => 'An exit is already recorded.']);
        }
        /** @var User $user */
        $user = $request->user();
        $exit = VentureExit::create($data + ['venture_id' => $venture->id, 'recorded_by' => $user->id, 'status' => 'pending']);
        app(RecordAuditEvent::class)->handle('venture.exit_recorded', $exit, [], ['kind' => $exit->kind]);

        return back()->with('status', 'exit-recorded');
    }
}
