<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Investing\Support\AngelAcademy;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S7-C1 and S7-C2 for investors: the portfolio, one page per investment, and goals (IN-12). */
class InvestmentController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $profile = InvestorAccess::profile($user);
        abort_if($profile === null, 403);
        $holdings = InvestorPortfolioController::holdings($user);
        $year = (string) now()->year;
        $thisYear = array_values(array_filter($holdings, fn (array $h): bool => str_starts_with($h['closedOnIso'], $year)));
        $focus = $profile->goal_sectors ?? [];

        return Inertia::render('investing/my-portfolio', [
            'holdings' => $holdings,
            'goals' => [
                'investments' => $profile->goal_investments, 'amount' => $profile->goal_amount, 'sectors' => $focus,
                'madeThisYear' => count($thisYear), 'investedThisYear' => array_sum(array_column($thisYear, 'amount')),
                'inFocus' => count(array_filter($holdings, fn (array $h): bool => in_array($h['sector'], $focus, true))),
            ],
            'settings' => ['public' => $profile->portfolio_public, 'amounts' => $profile->portfolio_amounts, 'stakes' => $profile->portfolio_stakes, 'url' => '/investors/'.$user->id],
            'sectors' => ProfileWizardController::SECTORS,
            'academy' => ['certificate' => AngelAcademy::certificate($user), 'courseUrl' => AngelAcademy::courseUrl()],
        ]);
    }

    public function show(Request $request, Venture $venture): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Updates::isInvestor($user, $venture) || $user->can('staff'), 403);
        $commitments = Commitment::where('venture_id', $venture->id)->where('user_id', $user->id)->where('status', 'closed')->get();
        $round = FundingRound::verified()->where('venture_id', $venture->id)->latest('closed_at')->first();
        $row = $round === null ? null : collect($round->cap_table)->firstWhere('investor_id', $user->id);
        $position = $round === null || $row === null ? null : ['shares' => $row['total'], 'percent' => round((float) $row['percent'], 2), 'asOf' => $round->closed_at->format('j M Y')];
        $exit = VentureExit::where('venture_id', $venture->id)->where('status', 'checked')->first();

        return Inertia::render('investing/investment', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'tagline' => $venture->tagline, 'sector' => $venture->sector],
            'invested' => (int) $commitments->sum('amount'),
            // QA E2E-32 The venture's milestones. Investors vote (extend or refund) when a milestone is missed; the vote is on
            // their escrow page, which also shows each release.
            'escrowReference' => EscrowPayment::whereIn('commitment_id', Commitment::where('venture_id', $venture->id)->where('user_id', $user->id)->select('id'))->latest('id')->value('reference'),
            'milestones' => Milestone::whereIn('milestone_plan_id', MilestonePlan::where('venture_id', $venture->id)->whereNotNull('published_at')->select('id'))
                ->orderBy('position')->get()->map(fn (Milestone $m): array => ['id' => $m->id, 'title' => $m->title, 'percent' => (int) $m->percent,
                    'status' => Milestone::STATUSES[$m->status] ?? $m->status, 'voting' => $m->status === 'voting',
                    'due' => $m->due_on?->format('j M Y')])->values(),
            'documents' => $commitments->pluck('legal_document_id')->filter()->values(),
            'position' => $position,
            'streak' => Updates::streak($venture),
            'updates' => VentureUpdate::where('venture_id', $venture->id)->orderByDesc('period')->limit(12)->get()->map(fn (VentureUpdate $u): array => [
                'period' => $u->period->format('F Y'), 'revenue' => $u->revenue, 'customers' => $u->customers, 'jobs' => $u->jobs, 'cash' => $u->cash,
                'highlights' => $u->highlights, 'asks' => $u->asks, 'onTime' => $u->onTime(),
            ])->values(),
            'planVsActual' => Updates::planVsActual($venture),
            'exit' => $exit === null ? null : ['kind' => VentureExit::KINDS[$exit->kind] ?? $exit->kind, 'on' => $exit->exit_on->format('j M Y'), 'value' => $exit->value, 'details' => $exit->details],
        ]);
    }

    public function goals(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = InvestorAccess::profile($user);
        abort_if($profile === null, 403);
        $data = $request->validate([
            'goal_investments' => ['nullable', 'integer', 'min:1', 'max:100'], 'goal_amount' => ['nullable', 'integer', 'min:1000'],
            'goal_sectors' => ['nullable', 'array'], 'goal_sectors.*' => [Rule::in(ProfileWizardController::SECTORS)],
        ]);
        $profile->update($data);

        return back()->with('status', 'goals-saved');
    }
}
