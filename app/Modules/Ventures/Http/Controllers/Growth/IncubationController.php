<?php

namespace App\Modules\Ventures\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Identity\Support\Industries;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\IncubationApplication;
use App\Modules\Ventures\Models\IncubationIntake;
use App\Modules\Ventures\Support\ListingView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S60 Incubators (organisations with their own logins, and HQ's own incubation) open intakes, read applications with the
 * venture passport and accept or decline. An accepted team joins the intake's cohort, if one is linked.
 */
class IncubationController extends Controller
{
    public function index(Request $request, Organisation $organisation): Response
    {
        $this->admin($request, $organisation);

        return Inertia::render('organisations/incubation', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name],
            'sectors' => Industries::labels(),
            'cohorts' => Cohort::whereHas('programme', fn ($q) => $q->where('organisation_id', $organisation->id))->latest()->get(['id', 'name'])
                ->map(fn (Cohort $c): array => ['id' => $c->id, 'name' => $c->name]),
            'intakes' => IncubationIntake::with(['applications' => fn ($q) => $q->with('venture')->latest(), 'cohort:id,name'])->where('organisation_id', $organisation->id)->latest()->get()
                ->map(fn (IncubationIntake $i): array => [
                    'id' => $i->id, 'title' => $i->title, 'description' => $i->description, 'status' => $i->isOpen() ? 'open' : 'closed', 'closes' => $i->closes_on?->format('j M Y'),
                    'seats' => $i->seats, 'cohort' => $i->cohort?->name, 'accepted' => $i->applications->where('status', 'accepted')->count(),
                    'applications' => $i->applications->where('status', '!=', 'withdrawn')->values()->map(fn (IncubationApplication $a): array => [
                        'id' => $a->id, 'venture' => $a->venture->name, 'tagline' => $a->venture->tagline, 'motivation' => $a->motivation, 'status' => $a->status,
                        'statusLabel' => IncubationApplication::STATUSES[$a->status] ?? $a->status, 'applied' => $a->created_at->format('j M Y'), 'note' => $a->decision_note,
                        'passport' => ListingView::for($a->venture),
                    ]),
                ]),
        ]);
    }

    public function store(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->admin($request, $organisation);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'description' => ['required', 'string', 'min:30', 'max:3000'],
            'sectors' => ['nullable', 'array'], 'sectors.*' => [Rule::in(array_keys(Industries::labels()))],
            'seats' => ['nullable', 'integer', 'min:1', 'max:1000'], 'closes_on' => ['nullable', 'date', 'after_or_equal:today'],
            'cohort_id' => ['nullable', Rule::exists('cohorts', 'id')],
        ], ['description.min' => 'Say what the programme offers, for how long and who it is for (at least 30 characters).', 'closes_on.after_or_equal' => 'The closing date cannot be in the past.']);
        IncubationIntake::create([...$data, 'organisation_id' => $organisation->id, 'status' => 'open', 'created_by' => $user->id]);

        return back()->with('status', 'Intake open. Approved ventures can now apply from their Grow tab.');
    }

    public function close(Request $request, IncubationIntake $intake): RedirectResponse
    {
        $this->admin($request, $intake->organisation);
        $intake->update(['status' => 'closed']);

        return back()->with('status', 'Intake closed. No new applications.');
    }

    public function decide(Request $request, IncubationApplication $application): RedirectResponse
    {
        $user = $this->admin($request, $application->intake->organisation);
        abort_unless($application->status === 'applied', 409);
        $data = $request->validate(['decision' => ['required', Rule::in(['accepted', 'declined'])], 'note' => ['required_if:decision,declined', 'nullable', 'string', 'max:500']],
            ['note.required_if' => 'Say why, so the founder knows what to work on.']);
        $application->update(['status' => $data['decision'], 'decision_note' => $data['note'] ?? null, 'decided_by' => $user->id, 'decided_at' => now()]);
        $venture = $application->venture;
        $intake = $application->intake;
        if ($data['decision'] === 'accepted' && $intake->cohort !== null && $venture->team_id !== null) {
            $intake->cohort->teams()->syncWithoutDetaching([$venture->team_id]);
        }
        app(RecordAuditEvent::class)->handle('incubation.'.$data['decision'], $application, [], ['intake' => $intake->id]);
        if ($venture->creator !== null) {
            app(Notifier::class)->send($venture->creator, Category::Ventures,
                $data['decision'] === 'accepted' ? $intake->organisation->name.' accepted '.$venture->name : $intake->organisation->name.' did not accept '.$venture->name.' this time',
                $data['decision'] === 'accepted' ? 'Welcome to "'.$intake->title.'". They will contact you about the start.' : (string) $data['note'],
                '/ventures/'.$venture->slug.'/grow#incubation', 'Open Grow', urgent: true);
        }

        return back()->with('status', $data['decision'] === 'accepted' ? 'Accepted. The founder was told.' : 'Declined with your reason. The founder was told.');
    }

    private function admin(Request $request, Organisation $organisation): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);

        return $user;
    }
}
