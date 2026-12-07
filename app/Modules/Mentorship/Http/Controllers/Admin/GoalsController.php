<?php

namespace App\Modules\Mentorship\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Mentorship\Support\GoalRollup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S5-B1 Platform roll-up of every team goal, by cohort, with the goals that need attention. */
class GoalsController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/goals', [
            'platform' => GoalRollup::for(null),
            'cohorts' => Cohort::with('programme.organisation:id,name')->latest('id')->limit(30)->get()->map(function (Cohort $c): array {
                $rollup = GoalRollup::for(DB::table('cohort_teams')->where('cohort_id', $c->id)->pluck('team_id'));

                return ['id' => $c->id, 'name' => $c->programme->organisation->name.' · '.$c->programme->name.' · '.$c->name] + array_diff_key($rollup, ['attention' => 1]);
            })->filter(fn (array $c): bool => $c['total'] > 0)->values(),
        ]);
    }
}
