<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\CheckinSurvey;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Pilot\PilotHealth;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Support\Excel\XlsxWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S11.2 The pilot cohort: marking it, its weekly health, and everyone's day-7 and day-30 check-ins. */
class PilotCohortController extends Controller
{
    public function admin(): Response
    {
        Gate::authorize('staff');
        $answered = CheckinSurvey::whereNotNull('answered_at')->pluck('score')->filter(fn ($s): bool => $s !== null)->map(fn ($s): int => (int) $s)->values()->all();

        return Inertia::render('admin/pilot', [
            'pilots' => Cohort::where('is_pilot', true)->orderBy('name')->get()->map(fn (Cohort $c): array => ['id' => $c->id, ...PilotHealth::for($c)]),
            'cohorts' => Cohort::with('programme.organisation')->latest('id')->limit(100)->get()->map(fn (Cohort $c): array => [
                'id' => $c->id, 'name' => $c->name, 'organisation' => $c->programme->organisation->name, 'pilot' => $c->is_pilot,
                'participants' => $c->participants()->count(),
            ]),
            'checkins' => [
                'sent' => CheckinSurvey::count(), 'answered' => count($answered), 'nps' => CheckinSurvey::nps($answered),
            ],
        ]);
    }

    public function toggle(Request $request, Cohort $cohort): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['pilot' => ['required', 'boolean']]);
        $before = ['is_pilot' => $cohort->is_pilot];
        $cohort->update(['is_pilot' => (bool) $data['pilot']]);
        app(RecordAuditEvent::class)->handle('pilot.marked', $cohort, $before, ['is_pilot' => $cohort->is_pilot]);

        return back()->with('status', 'pilot-updated');
    }

    public function export(): HttpResponse
    {
        Gate::authorize('staff');
        $rows = Cohort::where('is_pilot', true)->orderBy('name')->get()->map(fn (Cohort $c): array => PilotHealth::for($c));
        $workbook = (new XlsxWriter)
            ->sheet('Pilot health', ['Cohort', 'Organisation', 'Invited', 'Joined', '% joined', 'Active this week', 'Teams', 'Goals set', 'Sessions held', 'Sessions this week', 'Check-ins answered', 'Check-in score', 'Open problems', 'Onboarding complete'],
                $rows->map(fn (array $h): array => [$h['cohort'], $h['organisation'], $h['invited'], $h['joined'], $h['joinedPercent'], $h['active7'], $h['teams'], $h['goals'], $h['sessions'], $h['sessions7'], $h['checkins'], $h['nps'] ?? '', $h['open'], $h['onboarded'] ? 'Yes' : 'No'])->all())
            ->sheet('Check-in comments', ['Cohort', 'Day', 'Score', 'What is hard', 'What to add'],
                $rows->flatMap(fn (array $h) => array_map(fn (array $c): array => [$h['cohort'], $c['day'], $c['score'] ?? '', $c['hard'] ?? '', $c['wish'] ?? ''], $h['comments']))->all());
        [$bytes, $headers] = $workbook->download('grassroots-pilot-'.now()->toDateString().'.xlsx');

        return response($bytes, 200, $headers);
    }

    public function checkin(Request $request): Response
    {
        $survey = CheckinSurvey::where('user_id', $this->user($request)->id)->pending()->latest('day')->first();

        return Inertia::render('checkin', ['survey' => $survey === null ? null : ['id' => $survey->id, 'day' => $survey->day]]);
    }

    public function answer(Request $request, CheckinSurvey $survey): RedirectResponse
    {
        abort_unless($survey->user_id === $this->user($request)->id, 404);
        if ($request->boolean('dismiss')) {
            $survey->update(['dismissed_at' => now()]);

            return redirect('/dashboard');
        }
        $data = $request->validate([
            'score' => ['required', 'integer', 'between:0,10'],
            'hard' => ['nullable', 'string', 'max:2000'],
            'wish' => ['nullable', 'string', 'max:2000'],
        ]);
        $survey->update([...$data, 'answered_at' => now()]);

        return redirect('/dashboard')->with('status', 'checkin-thanks');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
