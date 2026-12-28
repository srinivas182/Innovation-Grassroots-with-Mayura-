<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\CampusAmbassadors;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\CriminalScreening;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S26 Part B The person's side of "Verified member": the steps, uploads and consents, then send to HQ. */
class TrustCheckController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        $check = TrustCheck::start($user);
        if ($check === null) {
            return to_route('dashboard');
        }
        $role = Role::from($check->role);
        $id = IdentityVerification::where('user_id', $user->id)->latest('id')->first();

        return Inertia::render('identity/trust-check', [
            'role' => ['value' => $role->value, 'label' => TrustCheck::roleLabel($check)],
            'status' => $check->status, 'statusLabel' => MemberCheck::STATUS_LABELS[$check->status] ?? $check->status,
            'note' => $check->decision_note,
            'steps' => array_map(fn (string $key, array $s): array => ['key' => $key] + $s, array_keys($steps = TrustCheck::steps($user, $check)), $steps),
            'readyToSend' => TrustCheck::readyToSend($user, $check),
            'identity' => $id === null ? null : ['status' => $id->status->label(), 'note' => $id->review_note],
            'documents' => $check->documents()->get()->map(fn (Document $d): array => ['id' => $d->id, 'name' => $d->original_name, 'kind' => $d->checklist_item]),
            'needsRegistration' => in_array($role, TrustCheck::ORGANISATION_ROLES, true),
            'isMentor' => $role === Role::Mentor,
            // S27 Campus ambassadors without a campus (added the role later, or their campus was released) choose one here.
            'campuses' => $role === Role::CampusAmbassador ? CampusAmbassadors::options() : [],
            'campusId' => CampusAmbassadors::campusOf($user)?->id,
            // S52 Automatic criminal record checks (HURU) when switched on.
            'screening' => ['enabled' => CriminalScreening::enabled(), 'status' => $check->criminal_status,
                'statusLabel' => $check->criminal_status !== null ? (MemberCheck::SCREENING[$check->criminal_status] ?? null) : null,
                'hasId' => $check->criminal_id_number !== null, 'nextDue' => $check->criminal_next_due_on?->format('j M Y'), 'consented' => $check->criminal_consent_at !== null],
        ]);
    }

    public function campus(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $check = $this->check($user);
        abort_unless($check->role === Role::CampusAmbassador->value, 404);
        $data = $request->validate(['campus_id' => ['required', 'integer', 'exists:campuses,id']], ['campus_id.required' => 'Choose your campus.']);
        CampusAmbassadors::claim($user, (int) $data['campus_id']);

        return back();
    }

    public function conduct(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $check = $this->check($user);
        $request->validate(['accept' => ['accepted']], ['accept.accepted' => 'Tick the box to accept the code of conduct.']);
        Consents::set($user, Consents::conductPurpose($check->role), true);

        return back();
    }

    public function criminalConsent(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $check = $this->check($user);
        $screening = CriminalScreening::enabled();
        $data = $request->validate([
            'accept' => ['accepted'],
            // S52 With automatic checks on, the provider needs the South African ID number; others are checked by HQ by hand.
            'not_sa' => ['sometimes', 'boolean'],
            'id_number' => [Rule::requiredIf($screening && ! $request->boolean('not_sa')), 'nullable', 'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && $value !== '' && ! CriminalScreening::validSaId(preg_replace('/\s+/', '', $value) ?? '')) {
                        $fail('Enter your 13-digit South African ID number as it is on your ID.');
                    }
                }],
        ], ['accept.accepted' => 'Tick the box to give permission for the check.', 'id_number.required' => 'Enter your South African ID number, or tick that you do not have one.']);
        $id = isset($data['id_number']) && ! $request->boolean('not_sa') ? preg_replace('/\s+/', '', (string) $data['id_number']) : null;
        $check->update(['criminal_consent_at' => now(), 'criminal_id_number' => $id]);
        app(RecordAuditEvent::class)->handle('trust_check.criminal_consent', $check, [], ['automatic' => $screening && $id !== null]);
        CriminalScreening::start($check->refresh());

        return back()->with('status', match (true) {
            $check->criminal_status === 'awaiting_capture' => 'Thank you. Next: have your fingerprints taken, free, at any PostNet or Jetline with your ID.',
            $check->criminal_status === 'ordered' => 'Thank you. Your check is with SAPS; results usually come within 2 to 48 hours.',
            default => 'Thank you. Permission recorded.',
        });
    }

    /** S52 Withdrawing permission stops yearly checks; HQ is told, because an approved member needs a current check. */
    public function criminalWithdraw(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $check = TrustCheck::start($user);
        abort_if($check === null || $check->criminal_consent_at === null, 404);
        $check->update(['criminal_consent_at' => null, 'criminal_id_number' => null, 'criminal_next_due_on' => null]);
        app(RecordAuditEvent::class)->handle('trust_check.criminal_consent_withdrawn', $check);
        foreach (User::role([Role::Admin->value, Role::Moderator->value])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Account, $user->name.' withdrew permission for criminal record checks',
                'Yearly checks have stopped. Decide whether their verification can stand.', '/admin/verifications/'.$check->id, 'Open');
        }

        return back()->with('status', 'Permission withdrawn. HQ will be in touch about your verification.');
    }

    public function upload(Request $request, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->user($request);
        $check = $this->check($user);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['registration', 'police_clearance'])],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
        ], ['file.mimes' => 'Upload a PDF, PNG or JPG.', 'file.max' => 'The file must be smaller than 10 MB.']);
        $document = $storage->store($request->file('file'), $check, $user);
        $document->update(['checklist_item' => $data['kind']]);
        app(RecordAuditEvent::class)->handle('trust_check.document_uploaded', $check, [], ['kind' => $data['kind']]);

        return back()->with('status', 'uploaded');
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        // S30 A second press (double click, or a slow connection) finds it already sent: say so, never a 409 page.
        $already = TrustCheck::start($user);
        if ($already !== null && in_array($already->status, [MemberCheck::SUBMITTED, MemberCheck::APPROVED], true)) {
            return back()->with('status', 'sent');
        }
        $check = $this->check($user);
        if (! TrustCheck::readyToSend($user, $check)) {
            return back()->withErrors(['send' => 'Finish the steps marked "You" first.']);
        }
        TrustCheck::send($user, $check);

        return back()->with('status', 'sent');
    }

    private function check(User $user): MemberCheck
    {
        $check = TrustCheck::start($user);
        abort_if($check === null, 404);
        abort_if($check->status === MemberCheck::APPROVED || $check->status === MemberCheck::SUBMITTED, 409, 'Your check is with HQ.');

        return $check;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
