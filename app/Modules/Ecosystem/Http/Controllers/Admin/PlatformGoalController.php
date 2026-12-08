<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\PlatformGoal;
use App\Modules\Ecosystem\Support\PlatformGoals;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S8-A1 Administrators set platform targets and choose which appear on the public dashboard. */
class PlatformGoalController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/platform-goals', [
            'goals' => PlatformGoals::progress(),
            'metrics' => array_map(fn (array $m): array => ['label' => $m[0], 'byVenture' => $m[1]], PlatformGoals::METRICS),
            'provinces' => Province::options(),
            'sectors' => ProfileWizardController::SECTORS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'metric' => ['required', Rule::in(array_keys(PlatformGoals::METRICS))],
            'period' => ['required', 'regex:/^\d{4}(-q[1-4])?$/'],
            'province' => ['nullable', Rule::enum(Province::class)],
            'sector' => ['nullable', Rule::in(ProfileWizardController::SECTORS)],
            'target' => ['required', 'integer', 'min:1'],
            'public' => ['boolean'],
        ]);
        if (! PlatformGoals::METRICS[$data['metric']][1] && (filled($data['province'] ?? null) || filled($data['sector'] ?? null))) {
            throw ValidationException::withMessages(['province' => 'Province and sector apply to venture figures only.']);
        }
        $exists = PlatformGoal::where(['metric' => $data['metric'], 'period' => $data['period'], 'province' => $data['province'] ?? null, 'sector' => $data['sector'] ?? null])->exists();
        if ($exists) {
            throw ValidationException::withMessages(['metric' => 'That goal already exists. Change its target instead.']);
        }
        /** @var User $user */
        $user = $request->user();
        PlatformGoal::create($data + ['created_by' => $user->id]);

        return back()->with('status', 'goal-saved');
    }

    public function update(Request $request, PlatformGoal $goal): RedirectResponse
    {
        Gate::authorize('admin');
        $goal->update($request->validate(['target' => ['sometimes', 'integer', 'min:1'], 'public' => ['sometimes', 'boolean']]));

        return back()->with('status', 'goal-saved');
    }

    public function destroy(PlatformGoal $goal): RedirectResponse
    {
        Gate::authorize('admin');
        $goal->delete();

        return back();
    }
}
