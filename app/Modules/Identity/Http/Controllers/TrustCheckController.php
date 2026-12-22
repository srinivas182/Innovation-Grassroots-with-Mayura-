<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\CampusAmbassadors;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Platform\Actions\RecordAuditEvent;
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
        $request->validate(['accept' => ['accepted']], ['accept.accepted' => 'Tick the box to give permission for the check.']);
        $check->update(['criminal_consent_at' => now()]);
        app(RecordAuditEvent::class)->handle('trust_check.criminal_consent', $check);

        return back();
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
