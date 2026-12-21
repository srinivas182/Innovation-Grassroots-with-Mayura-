<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Support\Kyc;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\KycProvider;
use App\Modules\Ventures\Documents\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** SH-05 Identity verification: ID document and selfie, optional company certificate. */
class IdentityVerificationController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $latest = IdentityVerification::where('user_id', $user->id)->latest('id')->first();

        return Inertia::render('identity/verify-identity', [
            'required' => Kyc::requiredFor($user),
            'verifiedAt' => $user->verified_at?->toDateString(),
            'latest' => $latest === null ? null : [
                'status' => $latest->status->value,
                'statusLabel' => $latest->status->label(),
                'submittedAt' => $latest->submitted_at->toDateString(),
                'reviewNote' => $latest->review_note,
            ],
        ]);
    }

    public function store(Request $request, KycProvider $kyc, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->user($request);
        abort_if($user->verified_at !== null, 409, 'You are already verified.');

        $pending = IdentityVerification::where('user_id', $user->id)->where('status', VerificationStatus::Submitted->value)->exists();
        if ($pending) {
            return back()->withErrors(['id_document' => 'Your documents are already waiting for review.']);
        }

        $image = ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'];
        $request->validate([
            'id_document' => $image,
            'selfie' => ['required', 'file', 'max:10240', 'mimes:png,jpg,jpeg'],
            'company_certificate' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['selfie.mimes' => 'Upload the selfie as a PNG or JPG photo.']);

        DB::transaction(function () use ($request, $user, $kyc, $storage): void {
            $hasCompany = $request->hasFile('company_certificate');
            $reference = $kyc->start($user, $hasCompany ? 'company' : 'person');
            $result = $kyc->result($reference);

            $verification = IdentityVerification::create([
                'user_id' => $user->id,
                'subject' => $hasCompany ? 'company' : 'person',
                'status' => VerificationStatus::Submitted,
                'provider_reference' => $reference,
                'provider_status' => $result->status,
                'provider_reasons' => $result->reasons,
                'applicant_note' => $request->input('note'),
                'submitted_at' => now(),
            ]);

            foreach (['id_document', 'selfie', 'company_certificate'] as $field) {
                $file = $request->file($field);
                if ($file instanceof UploadedFile) {
                    $storage->store($file, $verification, $user);
                }
            }

            app(RecordAuditEvent::class)->handle('kyc.submitted', $verification, [], ['provider_status' => $result->status]);
        });

        // S26 Part B Uploaded from the Verified member steps: back there.
        return $request->input('from') === 'trust' ? to_route('identity.trust.show')->with('status', 'uploaded')
            : to_route('identity.verification.show')->with('status', 'kyc-submitted');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
