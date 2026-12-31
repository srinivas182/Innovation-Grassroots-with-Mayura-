<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\CampusAmbassadors;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Models\MemberCheckRemark;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\CriminalScreening;
use App\Modules\Identity\Support\Locations;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorReference;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\BackgroundCheckProvider;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\VentureReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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
            'status' => ['nullable', Rule::in(['open', ...array_keys(MemberCheck::STATUS_LABELS)])],
        ]);
        // S28 Everyone not yet decided by default, so a new sign-up shows up straight away (still on their steps, or sent).
        $status = $filters['status'] ?? 'open';
        $statuses = $status === 'open' ? [MemberCheck::SUBMITTED, MemberCheck::IN_PROGRESS, MemberCheck::MORE_INFO] : [$status];
        $rows = MemberCheck::with('user:id,name,created_at,email_verified_at,mobile_verified_at,verified_at') // Issues 24 Dec: the steps need these (was 6/7 for approved members)
            ->when($filters['role'] ?? null, fn ($q, $r) => $q->where('role', $r))
            ->whereIn('status', $statuses)
            ->orderByRaw("case status when 'submitted' then 0 when 'more_info' then 1 else 2 end")
            ->orderByRaw('submitted_at is null')->oldest('submitted_at')->oldest('id')->limit(200)->get();

        return Inertia::render('admin/verifications/index', [
            // S64 Mohit 31 Dec, point 9: ventures are checked under Due diligence; say how many are waiting.
            'ventureReviews' => VentureReview::whereIn('status', VentureReview::ACTIVE)->count(),
            'rows' => $rows->map(fn (MemberCheck $c): array => [
                'id' => $c->id, 'name' => $c->user->name, 'role' => TrustCheck::roleLabel($c),
                'sent' => $c->submitted_at?->format('j M Y'), // Issues 24 Dec: days waiting only while HQ still has to act.
                'waitingDays' => $c->submitted_at === null || ! in_array($c->status, [MemberCheck::SUBMITTED, MemberCheck::MORE_INFO], true) ? null : (int) $c->submitted_at->diffInDays(now()),
                'joined' => $c->user->created_at?->format('j M Y'),
                'passed' => collect($steps = TrustCheck::steps($c->user, $c))->where('passed', true)->count(), 'total' => count($steps),
                'criminal' => $c->criminal_result, 'status' => MemberCheck::STATUS_LABELS[$c->status] ?? $c->status,
            ])->values(),
            'counts' => collect(['open' => 'All open'] + MemberCheck::STATUS_LABELS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label,
                'count' => MemberCheck::whereIn('status', $key === 'open' ? [MemberCheck::SUBMITTED, MemberCheck::IN_PROGRESS, MemberCheck::MORE_INFO] : [$key])
                    ->when($filters['role'] ?? null, fn ($q, $r) => $q->where('role', $r))->count()])->values(),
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
        $remarks = $check->remarks()->with('author:id,name')->latest()->get()->groupBy('step');
        $conduct = Consent::where('user_id', $person->id)->where('purpose', Consents::conductPurpose($check->role))->first();
        $idDocs = $id?->documents->map(fn (Document $d): array => $doc($d, 'ID document or selfie'))->all() ?? [];
        // S28 What each step rests on, so staff can open it from the step itself.
        $evidence = [
            'contact' => [
                ['text' => 'Mobile '.($person->mobile ?? '—').($person->mobile_verified_at ? ' confirmed '.$person->mobile_verified_at->format('j M Y H:i') : ' not confirmed')],
                ['text' => 'Email '.$person->email.($person->email_verified_at ? ' confirmed '.Carbon::parse($person->email_verified_at)->format('j M Y H:i') : ' not confirmed')],
            ],
            'identity' => $idDocs !== [] ? array_map(fn (array $d): array => ['doc' => $d], $idDocs)
                : [['text' => $person->verified_at !== null ? 'Verified before this check; no documents on file.' : 'Nothing uploaded yet.']],
            'conduct' => [
                ['text' => $conduct?->granted_at !== null ? 'Accepted '.$conduct->granted_at->format('j M Y H:i').' (version '.$conduct->version.')' : 'Not accepted yet.'],
                ['link' => ['label' => 'Read the code of conduct', 'url' => '/code-of-conduct']],
            ],
            'criminal_consent' => [['text' => $check->criminal_consent_at !== null ? 'Permission given '.$check->criminal_consent_at->format('j M Y H:i') : 'Not given yet.']],
            'application' => $application === null ? [['text' => 'Not sent yet.']] : [
                ['text' => 'Sent '.$application->submitted_at->format('j M Y').' · '.$application->years_experience.' years of experience'],
                ['link' => ['label' => 'Read the application', 'url' => '#mentor-h']],
            ],
            'references' => $application === null ? [] : $application->references->map(fn (MentorReference $r): array => [
                'text' => $r->name.' ('.$r->relationship.') '.$r->mobile.($r->checked_at !== null ? ' · called '.$r->checked_at->format('j M Y') : ' · not called yet'),
            ])->values()->all(),
            'registration' => $check->documents()->where('checklist_item', 'registration')->get()->map(fn (Document $d): array => ['doc' => $doc($d, 'Registration')])->all()
                ?: [['text' => 'Nothing uploaded yet.']],
            'campus' => [['text' => CampusAmbassadors::campusOf($person)?->label() ?? 'No campus chosen.']],
            'criminal' => [['text' => $check->criminal_result !== null
                ? (MemberCheck::CRIMINAL[$check->criminal_result] ?? $check->criminal_result).' · ref '.$check->criminal_reference.($check->criminal_checked_at ? ' · '.$check->criminal_checked_at->format('j M Y') : '')
                : 'No result yet.']],
        ];

        return Inertia::render('admin/verifications/show', [
            'check' => [
                'id' => $check->id, 'status' => $check->status, 'statusLabel' => MemberCheck::STATUS_LABELS[$check->status] ?? $check->status,
                'role' => TrustCheck::roleLabel($check), 'sent' => $check->submitted_at?->format('j M Y H:i'), 'note' => $check->decision_note,
                // S52 Automatic checks (HURU), when switched on.
                'screening' => ['enabled' => CriminalScreening::enabled(), 'provider' => CriminalScreening::provider()->label(), 'automatic' => CriminalScreening::provider()->automatic(),
                    'status' => $check->criminal_status, 'statusLabel' => $check->criminal_status !== null ? (MemberCheck::SCREENING[$check->criminal_status] ?? null) : null,
                    'idNumber' => CriminalScreening::masked($check->criminal_id_number), 'orderedAt' => $check->criminal_ordered_at?->format('j M Y H:i'),
                    'paymentUrl' => $check->criminal_payment_url, 'nextDue' => $check->criminal_next_due_on?->format('j M Y'), 'hold' => $check->criminal_hold_at !== null,
                    'accepted' => ! empty($check->criminal_raw['accepted_at'] ?? null), 'fromProvider' => $check->criminal_provider === 'huru'],
                'criminal' => ['result' => $check->criminal_result, 'reference' => $check->criminal_reference, 'note' => $check->criminal_note,
                    'evidence' => $check->criminal_document_id !== null && ($evidenceDoc = Document::find($check->criminal_document_id)) !== null
                        ? ['name' => $evidenceDoc->original_name, 'url' => app(DocumentStorage::class)->temporaryLink($evidenceDoc)] : null,
                    'provider' => app(BackgroundCheckProvider::class)->label(),
                    'checkedAt' => $check->criminal_checked_at?->format('j M Y'), 'consentAt' => $check->criminal_consent_at?->format('j M Y')],
            ],
            'person' => [
                'name' => $person->name, 'email' => $person->email, 'mobile' => $person->mobile, 'age' => $person->date_of_birth?->age,
                'roles' => $person->roleNames(), 'organisation' => $profile?->organisation_name,
                'campus' => CampusAmbassadors::campusOf($person)?->label(),
                'address' => implode(', ', array_filter([$profile?->street, $profile?->suburb, $profile?->city, $profile?->postal_code,
                    $profile?->country !== null ? Locations::country($profile->country) : null])),
            ],
            'steps' => array_map(fn (string $key, array $s): array => ['key' => $key] + $s + [
                'evidence' => $evidence[$key] ?? [],
                'remarks' => $remarks->get($key, collect())->map(fn (MemberCheckRemark $r): array => [
                    'id' => $r->id, 'body' => $r->body, 'by' => $r->author->name ?? 'Staff', 'at' => $r->created_at?->format('j M Y H:i'),
                ])->values(),
            ], array_keys($steps = TrustCheck::steps($person, $check)), $steps),
            'canApprove' => TrustCheck::readyToApprove($person, $check),
            'documents' => [
                ...($id?->documents->map(fn (Document $d): array => $doc($d, 'ID and selfie'))->all() ?? []),
                ...$check->documents()->get()->map(fn (Document $d): array => $doc($d, $d->checklist_item === 'police_clearance' ? 'Police clearance' : 'Registration'))->all(),
            ],
            'mentor' => $application === null ? null : [
                'id' => $application->id, 'toBeShown' => MentorVetting::toBeShown($person), 'motivation' => $application->motivation, 'experience' => $application->experience,
                'years' => $application->years_experience, 'linkedin' => $application->linkedin_url,
                'references' => $application->references->map(fn (MentorReference $r): array => ['id' => $r->id, 'name' => $r->name, 'relationship' => $r->relationship,
                    'mobile' => $r->mobile, 'email' => $r->email, 'checked' => $r->checked_at !== null,
                    'checkedAt' => $r->checked_at?->format('j M Y'), 'checkedBy' => $r->checked_by ? User::find($r->checked_by)?->name : null])->values(),
            ],
            'criminalOptions' => MemberCheck::CRIMINAL,
        ]);
    }

    /**
     * QA 23 Dec: a reference marked as called (or undone), saved with the rest of the verification page by POST. The PATCH
     * route was not saving on the test server, which blocked approvals.
     */
    public function reference(Request $request, MemberCheck $check, MentorReference $reference): RedirectResponse
    {
        Gate::authorize('staff');
        $application = MentorApplication::where('user_id', $check->user_id)->first();
        abort_unless($application !== null && $reference->mentor_application_id === $application->id, 404);
        abort_if($check->status === MemberCheck::APPROVED, 409);
        $checked = $request->boolean('checked');
        $reference->update(['checked_at' => $checked ? now() : null, 'checked_by' => $checked ? $request->user()?->id : null]);
        app(RecordAuditEvent::class)->handle('mentor.reference_'.($checked ? 'checked' : 'unchecked'), $application, [], ['reference' => $reference->id]);

        return back();
    }

    /** S28 A staff remark on one step (staff only). */
    public function remark(Request $request, MemberCheck $check): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'step' => ['required', 'string', Rule::in(array_keys(TrustCheck::steps($check->user, $check)))],
            'body' => ['required', 'string', 'max:1000'],
        ], ['body.required' => 'Write the remark first.']);
        $check->remarks()->create($data + ['user_id' => $request->user()?->id]);

        return back();
    }

    public function criminal(Request $request, MemberCheck $check): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'result' => ['required', Rule::in(array_keys(MemberCheck::CRIMINAL))],
            'reference' => ['required', 'string', 'max:80'],
            'note' => ['nullable', 'required_if:result,record', 'string', 'max:500'],
            'evidence' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ], ['reference.required' => 'Enter the SAPS or screening provider reference.', 'note.required_if' => 'Say what was found.']);
        /** @var User $staff */
        $staff = $request->user();
        TrustCheck::recordCriminal($check, $data['result'], $data['reference'], $data['note'] ?? null, $staff);
        // S52 Recorded by hand, even when HURU is on: marked as manual; a clear result ends any hold and sets the next yearly check.
        $check->update(['criminal_provider' => 'manual', 'criminal_status' => $check->criminal_status !== null ? 'done' : null,
            'criminal_hold_at' => $data['result'] === 'clear' ? null : $check->criminal_hold_at,
            'criminal_next_due_on' => $data['result'] === 'clear' ? now()->addMonthsNoOverflow(CriminalScreening::provider()->refreshMonths())->toDateString() : $check->criminal_next_due_on]);
        // S46 The provider's report or clearance certificate, kept with the check for staff only.
        $file = $request->file('evidence');
        if ($file instanceof UploadedFile) {
            $check->update(['criminal_document_id' => app(DocumentStorage::class)->store($file, $check, $staff)->id]);
        }

        return back()->with('status', 'Criminal record check result recorded.');
    }

    /**
     * S52 HQ's buttons for automatic checks: look the person up, run the check, fetch a late result, and decide on a
     * record found (accept it with a reason, or end the verification). Manual recording stays available beside these.
     */
    public function screening(Request $request, MemberCheck $check): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'action' => ['required', Rule::in(['lookup', 'order', 'fetch', 'accept', 'revoke'])],
            'note' => ['nullable', 'required_if:action,accept,revoke', 'string', 'max:1000'],
        ], ['note.required_if' => 'Write the reason. The person and the audit log see it.']);
        /** @var User $staff */
        $staff = $request->user();
        if (in_array($data['action'], ['lookup', 'order', 'fetch'], true)) {
            abort_unless(CriminalScreening::enabled() && $check->criminal_consent_at !== null, 409);
            abort_if($check->criminal_id_number === null, 422, 'This person has no South African ID number on file. Record the result by hand.');
        }
        $status = match ($data['action']) {
            'lookup' => (function () use ($check): string {
                CriminalScreening::lookup($check);

                return $check->criminal_status === 'ready' ? 'Fingerprints are on file. You can run the check.' : 'Not captured yet. We will tell you when they have been to a PostNet or Jetline.';
            })(),
            'order' => (function () use ($check, $staff): string {
                CriminalScreening::order($check, $staff);

                return $check->criminal_status === 'ordered' ? 'Check requested. The result usually comes within 2 to 48 hours.' : 'HURU could not be reached. Try again, or record the result by hand.';
            })(),
            'fetch' => CriminalScreening::fetch($check) ? 'Result received.' : 'No result yet.',
            'accept' => (function () use ($check, $staff, $data): string {
                abort_unless($check->criminal_result === 'record', 409);
                $check->update(['criminal_hold_at' => null, 'criminal_note' => trim(($check->criminal_note ? $check->criminal_note."\n" : '').'Accepted by '.$staff->name.': '.$data['note']),
                    'criminal_raw' => array_merge($check->criminal_raw ?? [], ['accepted_at' => now()->toIso8601String(), 'accepted_by' => $staff->id])]);
                app(RecordAuditEvent::class)->handle('trust_check.criminal_record_accepted', $check, [], ['note' => $data['note']]);

                return 'Recorded. The record no longer stands in the way.';
            })(),
            'revoke' => (function () use ($check, $staff, $data): string {
                $check->update(['criminal_hold_at' => null]);
                TrustCheck::decide($check, 'reject', $data['note'], $staff);

                return 'The verification has ended and the person has been told why.';
            })(),
            default => abort(422),
        };

        return back()->with('status', $status);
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
