<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S15.1 Founders set up the milestone plan investors see before they commit. */
class MilestoneController extends Controller
{
    public function edit(Venture $venture): Response
    {
        Gate::authorize('update', $venture);

        return Inertia::render('ventures/milestones', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'plan' => Milestones::present(Milestones::current($venture)),
            'required' => Milestones::required($venture),
            'locked' => Milestones::locked($venture),
            'raise' => Pitch::where('venture_id', $venture->id)->value('amount'),
            'limits' => ['max' => Milestones::MAX, 'firstMax' => Milestones::FIRST_MAX_PERCENT, 'threshold' => Milestones::THRESHOLD],
        ]);
    }

    public function save(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $request->validate([
            'publish' => ['boolean'],
            'milestones' => ['required', 'array', 'min:2', 'max:'.Milestones::MAX],
            'milestones.*.title' => ['required', 'string', 'max:160'],
            'milestones.*.evidence_required' => ['required', 'string', 'max:2000'],
            'milestones.*.percent' => ['required', 'numeric', 'min:1', 'max:100'],
            'milestones.*.due_on' => ['nullable', 'date'],
        ]);
        Milestones::save($venture, array_values($data['milestones']), $request->boolean('publish'));

        return back()->with('status', $request->boolean('publish') ? 'milestones-published' : 'milestones-saved');
    }
}
