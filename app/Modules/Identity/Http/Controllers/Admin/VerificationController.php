<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\CampusAmbassadors;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Support\Locations;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorReference;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S26 Part B HQ's one place to verify members (it replaces Identity checks and Mentor vetting): filter by role and
 * status, see every document, record the criminal record check, call references and decide.
 */
class VerificationController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        $filters = $request->validate([
            'role' => ['nullable', Rule::in(TrustCheck::roleValues())],
            'status' => ['nullable', Rule::in(array_keys(MemberCheck::STATUS_LABELS))],
        ]);
        $status = $filters['status'] ?? MemberCheck::SUBMITTED;
        $rows = MemberCheck::with('user:id,name,created_at')
            ->when($filters['role'] ?? null, fn ($q, $r) => $q->where('role', $r))
            ->where('status', $status)
            ->orderByRaw('submitted_at is null')->oldest('submitted_at')->oldest('id')->limit(200)->get();

        return Inertia::render('admin/verifications/index', [
            'rows' => $rows->map(fn (MemberCheck $c): array => [
                'id' => $c->id, 'name' => $c->user->name, 'role' => TrustCheck::roleLabel($c),
                'sent' => $c->submitted_at?->format('j M Y'), 'waitingDays' => $c->submitted_at === null ? null : (int) $c->submitted_at->diffInDays(now()),
                'joined' => $c->user->created_at?->format('j M Y'),
                'passed' => collect($steps = TrustCheck::steps($c->user, $c))->where('passed', true)->count(), 'total' => count($steps),
                'criminal' => $c->criminal_result,
            ])->values(),
            'counts' => collect(MemberCheck::STATUS_LABELS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label,
                'count' => MemberCheck::where('status', $key)->when($filters['role'] ?? null, fn ($q, $r) => $q->where('role', $r))->count()])->values(),
            'roles' => array_map(fn (Role $r): array => ['value' => $r->value, 'label' => $r->label()], TrustCheck::ROLES),
            'filters' => ['role' => $filters['role'] ?? '', 'status' => $status],
        ]);
    }

    public function show(MemberCheck $check, DocumentStorage $storage): Response
    {
        Gate::authorize('staff');
        $person = $check->user;
        $profile = $person->profile;
        $id = IdentityVerification::with('documents')->where('user_id', $person->id)->latest('id')->first();
        $application = MentorApplication::with('references')->where('user_id', $person->id)->latest('id')->first();
        $doc = fn (Document $d, string $kind): array => ['id' => $d->id, 'name' => $d->original_name, 'kind' => $kind, 'type' => $d->mime_type, 'url' => $storage->temporaryLink($d)];

        return Inertia::render('admin/verifications/show', [
            'check' => [
                'id' => $check->id, 'status' => $check->status, 'statusLabel' => MemberCheck::STATUS_LABELS[$check->status] ?? $check->status,
                'role' => TrustCheck::roleLabel($check), 'sent' => $check->submitted_at?->format('j M Y H:i'), 'note' => $check->decision_note,
                'criminal' => ['result' => $check->criminal_result, 'reference' => $check->criminal_reference, 'note' => $check->criminal_note,
                    'checkedAt' => $check->criminal_checked_at?->format('j M Y'), 'consentAt' => $check->criminal_consent_at?->format('j M Y')],
            ],
            'person' => [
                'name' => $person->name, 'email' => $person->email, 'mobile' => $person->mobile, 'dateOfBirth' => $person->date_of_birth?->format('j M Y'),
                'roles' => $person->roleNames(), 'organisation' => $profile?->organisation_name,
                'campus' => CampusAmbassadors::campusOf($person)?->label(),
                'address' => implode(', ', array_filter([$profile?->street, $profile?->suburb, $profile?->city, $profile?->postal_code,
                    $profile?->country !== null ? Locations::country($profile->country) : null])),
            ],
            'steps' => array_map(fn (string $key, array $s): array => ['key' => $key] + $s, array_keys($steps = TrustCheck::steps($person, $check)), $steps),
            'canApprove' => TrustCheck::readyToApprove($person, $check),
            'documents' => [
                ...($id?->documents->map(fn (Document $d): array => $doc($d, 'ID and selfie'))->all() ?? []),
                ...$check->documents()->get()->map(fn (Document $d): array => $doc($d, $d->checklist_item === 'police_clearance' ? 'Police clearance' : 'Registration'))->all(),
            ],
            'mentor' => $application === null ? null : [
                'id' => $application->id, 'motivation' => $application->motivation, 'experience' => $application->experience,
                'years' => $application->years_experience, 'linkedin' => $application->linkedin_url,
                'references' => $application->references->map(fn (MentorReference $r): array => ['id' => $r->id, 'name' => $r->name, 'relationship' => $r->relationship,
                    'mobile' => $r->mobile, 'email' => $r->email, 'checked' => $r->checked_at !== null])->values(),
            ],
            'criminalOptions' => MemberCheck::CRIMINAL,
        ]);
    }

    public function criminal(Request $request, MemberCheck $check): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'result' => ['required', Rule::in(array_keys(MemberCheck::CRIMINAL))],
            'reference' => ['required', 'string', 'max:80'],
            'note' => ['nullable', 'required_if:result,record', 'string', 'max:500'],
        ], ['reference.required' => 'Enter the SAPS or screening provider reference.', 'note.required_if' => 'Say what was found.']);
        /** @var User $staff */
        $staff = $request->user();
        TrustCheck::recordCriminal($check, $data['result'], $data['reference'], $data['note'] ?? null, $staff);

        return back();
    }

    public function decide(Request $request, MemberCheck $check): RedirectResponse
    {
        Gate::authorize('staff');
        abort_if($check->status === MemberCheck::APPROVED, 409);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject', 'more_info'])],
            'note' => ['nullable', 'required_unless:decision,approve', 'string', 'max:1000'],
        ], ['note.required_unless' => 'Tell the person why, so they know what to do next.']);
        if ($data['decision'] === 'approve' && ! TrustCheck::readyToApprove($check->user, $check)) {
            return back()->withErrors(['decision' => 'Every step must pass before approval, including a clear criminal record check.']);
        }
        /** @var User $staff */
        $staff = $request->user();
        TrustCheck::decide($check, $data['decision'], $data['note'] ?? null, $staff);

        return to_route('identity.admin.verifications.index')->with('status', 'decided');
    }
}
