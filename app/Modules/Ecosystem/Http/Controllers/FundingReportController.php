<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\FundingReportEdition;
use App\Modules\Ecosystem\Support\FundingReport;
use App\Modules\Ecosystem\Support\Seo;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S7-D2 The SA Startup Funding Report: free summary for everyone, premium edition and CSV for subscribers. */
class FundingReportController extends Controller
{
    public function index(Request $request): Response
    {
        $latest = FundingReportEdition::latest('quarter')->first();

        return $this->render($request, $latest);
    }

    public function show(Request $request, string $quarter): Response
    {
        abort_unless(FundingReport::valid($quarter), 404);

        return $this->render($request, FundingReportEdition::where('quarter', $quarter)->firstOrFail());
    }

    public function csv(Request $request, string $quarter): HttpResponse
    {
        abort_unless(FundingReport::valid($quarter), 404);
        $edition = FundingReportEdition::where('quarter', $quarter)->firstOrFail();
        abort_unless(FundingReport::hasPremium($request->user()), 403);

        return response(FundingReport::csv($edition->data), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="sa-startup-funding-report-'.$quarter.'.csv"',
        ]);
    }

    public function admin(Request $request): Response
    {
        Gate::authorize('staff');
        $quarters = FundingReport::quarters();
        $quarter = (string) $request->query('quarter', $quarters[0] ?? FundingReport::quarterOf(now()));
        abort_unless(FundingReport::valid($quarter), 404);

        return Inertia::render('admin/funding-report', [
            'quarter' => $quarter,
            'quarters' => $quarters,
            'preview' => FundingReport::build($quarter),
            'editions' => FundingReportEdition::latest('quarter')->get(['quarter', 'published_at'])->map(fn (FundingReportEdition $e): array => [
                'quarter' => $e->quarter, 'label' => FundingReport::label($e->quarter), 'publishedOn' => $e->published_at->toFormattedDateString(),
            ])->values(),
            'commentary' => FundingReportEdition::where('quarter', $quarter)->value('commentary'),
            'verifiedRounds' => FundingRound::verified()->count(),
            'onSaleAfter' => FundingReport::ON_SALE_AFTER,
        ]);
    }

    public function publish(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['quarter' => ['required', 'regex:/^\d{4}-q[1-4]$/'], 'commentary' => ['nullable', 'string', 'max:5000']]);
        /** @var User $user */
        $user = $request->user();
        $edition = FundingReportEdition::updateOrCreate(['quarter' => $data['quarter']], [
            'commentary' => $data['commentary'] ?? null, 'data' => FundingReport::build($data['quarter']), 'published_by' => $user->id, 'published_at' => now(),
        ]);
        app(RecordAuditEvent::class)->handle('funding_report.published', $edition, [], ['quarter' => $edition->quarter]);

        return back()->with('status', 'report-published');
    }

    private function render(Request $request, ?FundingReportEdition $edition): Response
    {
        $premium = FundingReport::hasPremium($request->user());
        $plan = Plan::where('key', 'funding_report')->where('active', true)->first();
        $data = $edition === null ? null : ($premium ? $edition->data : FundingReport::summary($edition->data));
        $title = $edition === null ? 'SA Startup Funding Report' : 'SA Startup Funding Report '.FundingReport::label($edition->quarter);

        return Inertia::render('public/funding-report', [
            'edition' => $data === null || $edition === null ? null : $data + ['commentary' => $edition->commentary, 'publishedOn' => $edition->published_at->toFormattedDateString()],
            'editions' => FundingReportEdition::latest('quarter')->pluck('quarter')->map(fn (string $q): array => ['quarter' => $q, 'label' => FundingReport::label($q)])->values(),
            'premium' => $premium,
            'onSale' => FundingReport::onSale() && $plan !== null,
            'price' => $plan?->price_cents,
        ])->withViewData(['meta' => Seo::page($title,
            'Rounds, money raised, and funded ventures by province, from rounds checked by the Grassroots Enterprise team. Groups under five ventures are merged so no venture can be identified.',
            [['@context' => 'https://schema.org', '@type' => 'Report', 'name' => $title, 'url' => url()->current(), 'inLanguage' => 'en-ZA',
                'publisher' => ['@type' => 'Organization', 'name' => Seo::SITE_NAME, 'url' => url('/')],
                'datePublished' => $edition?->published_at->toIso8601String()]])]);
    }
}
