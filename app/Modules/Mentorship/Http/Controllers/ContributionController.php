<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Support\FundingReport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S48 A mentor's contribution (minutes 23 Dec, point 11): sessions, hours, team progress, money and milestones, team by
 * team, with money by month and quarter and supplier payments. The mentor sees their own; their organisation's admins,
 * their funder and staff see it too.
 */
class ContributionController extends Controller
{
    public function show(Request $request, ?User $mentor = null): Response
    {
        $viewer = $this->viewer($request);
        $mentor ??= $viewer;
        abort_unless($mentor->hasRole('mentor') && FundingReport::canSeeContribution($viewer, $mentor), 403);

        return Inertia::render('mentorship/contribution', FundingReport::contribution($mentor) + [
            'own' => $viewer->is($mentor),
            'csv' => $viewer->is($mentor) ? '/mentor/contribution.csv' : '/mentors/'.$mentor->id.'/contribution.csv',
        ]);
    }

    public function csv(Request $request, ?User $mentor = null): \Illuminate\Http\Response
    {
        $viewer = $this->viewer($request);
        $mentor ??= $viewer;
        abort_unless($mentor->hasRole('mentor') && FundingReport::canSeeContribution($viewer, $mentor), 403);

        return response(FundingReport::csv(MentorInvestment::where('mentor_id', $mentor->id)->orderBy('spent_on')->get()), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="mentor-funding-'.Str::slug($mentor->name).'-'.now()->format('Y-m-d').'.csv"',
        ]);
    }

    private function viewer(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
