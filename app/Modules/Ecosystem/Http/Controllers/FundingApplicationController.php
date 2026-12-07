<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\FundingApplication;
use App\Modules\Ecosystem\Models\FundingProgramme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Application tracker: save a programme, tick its checklist, record status. */
class FundingApplicationController extends Controller
{
    public function store(Request $request, FundingProgramme $programme): RedirectResponse
    {
        abort_unless($programme->published, 404);
        FundingApplication::firstOrCreate(['user_id' => $this->user($request)->id, 'funding_programme_id' => $programme->id], ['status' => 'planning']);

        return back()->with('status', 'funding-tracked');
    }

    public function update(Request $request, FundingApplication $application): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($application->user_id === $user->id, 403);

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(FundingApplication::STATUSES)],
            'checklist_done' => ['sometimes', 'array'],
            'checklist_done.*' => [Rule::in($application->programme->checklist ?? [])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'venture_id' => ['sometimes', 'nullable', Rule::exists('ventures', 'id')->where('created_by', $user->id)],
        ]);

        if (($data['status'] ?? null) === 'submitted' && $application->submitted_on === null) {
            $data['submitted_on'] = today();
        }
        $application->update($data);

        return back();
    }

    public function destroy(Request $request, FundingApplication $application): RedirectResponse
    {
        abort_unless($application->user_id === $this->user($request)->id, 403);
        $application->delete();

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
