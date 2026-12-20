<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Mentorship\Models\AdvisorAgreement;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MentorOffer;
use App\Modules\Mentorship\Models\Mentorship;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * QA GE-012 Two places a mentor reaches from the menu: the investment ledger of every team they mentor, and the
 * funded milestones waiting for (or given) their recommendation.
 */
class MentorWorkController extends Controller
{
    public function ledger(Request $request): Response
    {
        $user = $this->mentor($request);
        $mentorships = Mentorship::with('team:id,name,slug')->where('mentor_id', $user->id)->orderByDesc('started_at')->get();
        $totals = MentorInvestment::where('mentor_id', $user->id)->get()->groupBy('team_id');

        $offer = MentorOffer::where('mentor_id', $user->id)->first();
        $agreements = AdvisorAgreement::with('venture:id,team_id')->where('mentor_id', $user->id)->get()->keyBy(fn (AdvisorAgreement $a) => $a->venture->team_id);

        return Inertia::render('mentorship/ledger-index', [
            'teams' => $mentorships->unique('team_id')->map(function (Mentorship $m) use ($totals, $agreements): array {
                $agreement = $agreements->get($m->team_id);

                return [
                    'name' => $m->team->name, 'slug' => $m->team->slug, 'active' => $m->status === 'active',
                    'total' => (int) ($totals->get($m->team_id)?->sum('amount') ?? 0), 'entries' => $totals->get($m->team_id)?->count() ?? 0,
                    // QA E2E-18 The stake side of the ledger: a signed advisor agreement, if there is one.
                    'equity' => $agreement === null ? null : ['percent' => (float) $agreement->equity_percent, 'months' => (int) $agreement->term_months,
                        'status' => $agreement->status, 'vestedPercent' => ! $agreement->term_months ? 0
                            : round(min(1, $m->started_at->diffInMonths(now()) / $agreement->term_months) * (float) $agreement->equity_percent, 2)],
                ];
            })->values(),
            // What the mentor's offer asks for, which becomes shares only through an advisor agreement when the venture goes to market.
            'terms' => $offer === null || $offer->ask !== 'equity' ? null : ['percent' => (float) $offer->equity_percent, 'vestingMonths' => (int) $offer->vesting_months],
        ]);
    }

    public function milestones(Request $request): Response
    {
        $user = $this->mentor($request);
        $milestones = Milestone::with('plan.venture:id,name,slug')->where('mentor_id', $user->id)->orderByRaw("case when status = 'submitted' then 0 else 1 end")->latest('submitted_at')->get();

        return Inertia::render('mentorship/milestones-index', [
            'milestones' => $milestones->map(fn (Milestone $m): array => [
                'id' => $m->id, 'title' => $m->title, 'venture' => $m->plan->venture->name, 'status' => $m->status, 'statusLabel' => Milestone::STATUSES[$m->status] ?? $m->status,
                'submitted' => $m->submitted_at?->format('j M Y'), 'needsYou' => $m->status === 'submitted' && $m->recommended_at === null,
            ])->values(),
        ]);
    }

    private function mentor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole('mentor'), 403);

        return $user;
    }
}
