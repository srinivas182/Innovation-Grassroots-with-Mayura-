<?php

namespace App\Modules\Platform\Operations\Http;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Support\PlatformGoals;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Operations\Analytics;
use App\Support\Excel\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S8-A2 Funnel, engagement, revenue and goals for the operator, with an Excel export. */
class AnalyticsController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        [$from, $to] = $this->range($request);

        return Inertia::render('admin/analytics', [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'funnel' => Analytics::funnel($from, $to),
            'engagement' => Analytics::engagement(),
            'revenue' => Analytics::revenue(),
            'goals' => PlatformGoals::progress(),
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        Gate::authorize('staff');
        [$from, $to] = $this->range($request);
        $workbook = (new XlsxWriter)
            ->sheet('Funnel', ['Step', 'People', '% of registered'], array_map(fn (array $r): array => [$r['step'], $r['people'], $r['percent']], Analytics::funnel($from, $to)))
            ->sheet('Engagement', ['Week starting', 'Active people', 'Sessions logged', 'Team weekly updates', 'Venture monthly updates', 'Messages'], Analytics::engagement())
            ->sheet('Revenue', ['Month', 'Plan', 'Invoices paid', 'Rand (incl. VAT)'], Analytics::revenue())
            ->sheet('Goals', ['Figure', 'Period', 'Province or sector', 'Target', 'Actual', '% of target', 'Public'],
                array_map(fn (array $g): array => [$g['label'], $g['periodLabel'], $g['scope'] ?? 'All', $g['target'], $g['actual'], $g['percent'], $g['public'] ? 'Yes' : 'No'], PlatformGoals::progress()));
        app(RecordAuditEvent::class)->handle('analytics.exported', null, [], ['from' => $from->toDateString(), 'to' => $to->toDateString()]);
        [$bytes, $headers] = $workbook->download('grassroots-analytics-'.$from->toDateString().'-to-'.$to->toDateString().'.xlsx');

        return response($bytes, 200, $headers);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = isset($data['to']) ? Carbon::parse($data['to'], 'Africa/Johannesburg')->endOfDay() : now('Africa/Johannesburg')->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'], 'Africa/Johannesburg')->startOfDay() : $to->copy()->subDays(89)->startOfDay();

        return [$from, $to];
    }
}
