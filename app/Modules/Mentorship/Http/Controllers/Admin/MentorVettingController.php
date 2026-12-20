<?php

namespace App\Modules\Mentorship\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorReference;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Achievements\Achievements;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** PT-03 Mentor vetting queue. */
class MentorVettingController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        $rows = MentorApplication::with('user')->where('status', MentorApplication::SUBMITTED)->oldest('submitted_at')->get();

        return Inertia::render('admin/mentors/index', [
            'queue' => $rows->map(fn (MentorApplication $a): array => [
                'id' => $a->id, 'name' => $a->user->name, 'sectors' => $a->sectors, 'years' => $a->years_experience,
                'waiting' => $a->submitted_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
                'waitingDays' => (int) $a->submitted_at->diffInDays(now()),
                'passed' => collect(MentorVetting::steps($a->user, $a))->where('passed', true)->count(),
                'total' => count(MentorVetting::steps($a->user, $a)),
            ]),
        ]);
    }

    /** @var array<string, array{who: string, how: string}> */
    private const STEP_HELP = [
        'identity' => ['who' => 'Staff', 'how' => 'Approve their ID in Identity checks.'],
        'conduct' => ['who' => 'Applicant', 'how' => 'They accept the mentor code of conduct in Settings › Consent and conduct.'],
        'references' => ['who' => 'Staff', 'how' => 'Call each reference below and tick them off.'],
        'background' => ['who' => 'Staff', 'how' => 'Record the criminal record check result below.'],
        'onboarding' => ['who' => 'Applicant', 'how' => 'They finish the mentor onboarding course (needed before they can take teams, not before approval).'],
    ];

    public function show(MentorApplication $application): Response
    {
        Gate::authorize('staff');
        $application->load(['user', 'references']);

        return Inertia::render('admin/mentors/show', [
            'application' => [
                'id' => $application->id, 'status' => $application->status, 'motivation' => $application->motivation,
                'experience' => $application->experience, 'years' => $application->years_experience,
                'expertise' => $application->expertise, 'sectors' => $application->sectors, 'linkedin' => $application->linkedin_url,
                'backgroundCheck' => $application->background_check, 'waiting' => $application->submitted_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
                'decisionNote' => $application->decision_note,
            ],
            'person' => ['name' => $application->user->name, 'email' => $application->user->email, 'mobile' => $application->user->mobile],
            'references' => $application->references->map(fn (MentorReference $r): array => [
                'id' => $r->id, 'name' => $r->name, 'relationship' => $r->relationship, 'email' => $r->email,
                'mobile' => $r->mobile, 'checked' => $r->checked_at !== null,
            ]),
            // QA E2E-01 Each step says who completes it and where, so nothing looks like a missing switch.
            'steps' => collect(MentorVetting::steps($application->user, $application))->map(fn (array $s, string $key): array => ['key' => $key, 'label' => $s['label'], 'passed' => $s['passed']] + self::STEP_HELP[$key])->values(),
            'identityCheck' => IdentityVerification::where('user_id', $application->user_id)->latest('id')->value('id'),
            'canApprove' => MentorVetting::readyForApproval($application->user, $application),
        ]);
    }

    public function checkReference(Request $request, MentorApplication $application, MentorReference $reference): RedirectResponse
    {
        Gate::authorize('staff');
        abort_unless($reference->mentor_application_id === $application->id, 404);
        $checked = $request->boolean('checked');

        /** @var User $staff */
        $staff = $request->user();
        $reference->update(['checked_at' => $checked ? now() : null, 'checked_by' => $checked ? $staff->id : null]);
        app(RecordAuditEvent::class)->handle('mentor.reference_'.($checked ? 'checked' : 'unchecked'), $application, [], ['reference' => $reference->id]);

        return back();
    }

    public function background(Request $request, MentorApplication $application): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['result' => ['required', Rule::in(['pending', 'passed', 'failed'])]]);

        $before = ['background_check' => $application->background_check];
        $application->update(['background_check' => $data['result']]);
        app(RecordAuditEvent::class)->handle('mentor.background_check', $application, $before, ['background_check' => $data['result']]);

        return back();
    }

    public function decide(Request $request, MentorApplication $application): RedirectResponse
    {
        Gate::authorize('staff');
        abort_unless($application->status === MentorApplication::SUBMITTED, 409);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'required_if:decision,reject', 'string', 'max:1000'],
        ]);

        if ($data['decision'] === 'approve' && ! MentorVetting::readyForApproval($application->user, $application)) {
            return back()->withErrors(['decision' => 'Every vetting step must pass before approval.']);
        }

        /** @var User $staff */
        $staff = $request->user();
        $application->update([
            'status' => $data['decision'] === 'approve' ? MentorApplication::APPROVED : MentorApplication::REJECTED,
            'decision_note' => $data['note'] ?? null, 'decided_by' => $staff->id, 'decided_at' => now(),
        ]);
        app(RecordAuditEvent::class)->handle('mentor.'.$data['decision'], $application, [], ['note' => $data['note'] ?? null]);
        if ($data['decision'] === 'approve') {
            // S22.5 Vetting passed: a verifiable mentor accreditation.
            Achievements::issue($application->user, 'mentor_accreditation', 'Accredited mentor: identity, references, background check, training and code of conduct',
                'Grassroots Enterprise', $application);
        }

        app(Notifier::class)->send($application->user, Category::Mentoring, $data['decision'] === 'approve' ? 'You are approved as a mentor' : 'Your mentor application was not approved', $data['note'] ?? null, '/mentor/status', 'View', urgent: true);

        return to_route('mentorship.admin.index');
    }
}
