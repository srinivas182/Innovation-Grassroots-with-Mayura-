<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** PT-02 KYC review queue: oldest first, with waiting time. Staff make the final decision. */
class KycQueueController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        $rows = IdentityVerification::with('user:id,name,email')
            ->whereIn('status', [VerificationStatus::Submitted->value, VerificationStatus::MoreInfo->value])
            ->oldest('submitted_at')->get();

        return Inertia::render('admin/kyc/index', [
            'queue' => $rows->map(fn (IdentityVerification $v): array => [
                'id' => $v->id, 'name' => $v->user->name, 'email' => $v->user->email,
                'roles' => $v->user->roleNames(), 'subject' => $v->subject,
                'status' => $v->status->value, 'statusLabel' => $v->status->label(),
                'providerStatus' => $v->provider_status,
                'submittedAt' => $v->submitted_at->toDateTimeString(),
                'waiting' => $v->submitted_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
                'waitingHours' => (int) $v->submitted_at->diffInHours(now()),
            ]),
            'decidedToday' => IdentityVerification::whereDate('reviewed_at', today())->count(),
        ]);
    }

    public function show(IdentityVerification $verification, DocumentStorage $storage): Response
    {
        Gate::authorize('staff');
        $verification->load(['user', 'documents']);

        return Inertia::render('admin/kyc/show', [
            'verification' => [
                'id' => $verification->id, 'subject' => $verification->subject,
                'status' => $verification->status->value, 'statusLabel' => $verification->status->label(),
                'providerReference' => $verification->provider_reference, 'providerStatus' => $verification->provider_status,
                'providerReasons' => $verification->provider_reasons ?? [], 'applicantNote' => $verification->applicant_note,
                'reviewNote' => $verification->review_note, 'submittedAt' => $verification->submitted_at->toDateTimeString(),
                'waiting' => $verification->submitted_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
            ],
            'person' => [
                'name' => $verification->user->name, 'email' => $verification->user->email, 'mobile' => $verification->user->mobile,
                'dateOfBirth' => $verification->user->date_of_birth?->toDateString(), 'roles' => $verification->user->roleNames(),
            ],
            'documents' => $verification->documents->map(fn (Document $d): array => [
                'id' => $d->id, 'name' => $d->original_name, 'type' => $d->mime_type, 'url' => $storage->temporaryLink($d),
            ]),
        ]);
    }

    public function decide(Request $request, IdentityVerification $verification): RedirectResponse
    {
        Gate::authorize('staff');
        abort_if(in_array($verification->status, [VerificationStatus::Approved, VerificationStatus::Rejected], true), 409);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject', 'more_info'])],
            'note' => ['nullable', 'required_unless:decision,approve', 'string', 'max:1000'],
        ], ['note.required_unless' => 'Tell the person why, so they know what to do next.']);

        $status = match ($data['decision']) {
            'approve' => VerificationStatus::Approved,
            'reject' => VerificationStatus::Rejected,
            default => VerificationStatus::MoreInfo,
        };

        /** @var User $staff */
        $staff = $request->user();
        $verification->update([
            'status' => $status, 'review_note' => $data['note'] ?? null,
            'reviewed_by' => $staff->id, 'reviewed_at' => now(),
        ]);

        $person = $verification->user;
        if ($status === VerificationStatus::Approved) {
            $person->forceFill(['verified_at' => now()])->save();
        }

        app(RecordAuditEvent::class)->handle('kyc.'.$data['decision'], $verification, [], ['note' => $data['note'] ?? null]);

        app(Notifier::class)->send($person, Category::Account, 'Identity check: '.$status->label(), $data['note'] ?? null, '/verify-identity', 'View', urgent: true);

        return to_route('identity.admin.kyc.index')->with('status', 'kyc-decided');
    }
}
