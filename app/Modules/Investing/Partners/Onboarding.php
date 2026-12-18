<?php

namespace App\Modules\Investing\Partners;

use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * S22.3 Partner onboarding: staff record five checks, one person sends the application for approval, and a different
 * staff member approves it. Approval creates the partner in Admin → Investment partners with the production checks
 * already recorded (S18.1), switched off until an administrator assigns it a role.
 */
class Onboarding
{
    public const CHECKS = [
        'licence' => 'Licence number checked on the regulator\'s register',
        'company' => 'Company checked (CIPC registration, directors, FICA on the company)',
        'contract' => 'Contract signed, with its expiry date',
        'test' => 'Sandbox or test transaction completed',
        'data_protection' => 'Data-protection terms agreed (POPIA operator agreement)',
    ];

    public static function record(PartnerApplication $application, string $key, bool $passed, ?string $note, User $staff): void
    {
        abort_unless(array_key_exists($key, self::CHECKS), 404);
        abort_if(in_array($application->status, ['approved', 'rejected'], true), 409);
        $checks = $application->checks ?? [];
        $checks[$key] = ['passed' => $passed, 'note' => $note, 'by' => $staff->id, 'by_name' => $staff->name, 'at' => now()->toIso8601String()];
        $application->update(['checks' => $checks, 'status' => $application->status === 'submitted' ? 'in_review' : $application->status]);
        app(RecordAuditEvent::class)->handle('partner_application.check', $application, [], ['check' => $key, 'passed' => $passed]);
    }

    /** @return list<string> the checks that have not passed yet */
    public static function missing(PartnerApplication $application): array
    {
        $missing = [];
        foreach (self::CHECKS as $key => $label) {
            if (! ($application->checks[$key]['passed'] ?? false)) {
                $missing[] = $label;
            }
        }
        if ($application->contract_document_id === null || $application->contract_expires_on === null) {
            $missing[] = 'Signed contract uploaded with its expiry date';
        }

        return array_values(array_unique($missing));
    }

    public static function submitForApproval(PartnerApplication $application, User $staff): ?string
    {
        if (self::missing($application) !== []) {
            return 'Still to do: '.implode('; ', self::missing($application)).'.';
        }
        $application->update(['status' => 'awaiting_approval', 'submitted_by' => $staff->id, 'submitted_for_approval_at' => now()]);
        app(RecordAuditEvent::class)->handle('partner_application.submitted', $application);

        return null;
    }

    public static function approve(PartnerApplication $application, User $approver, ?string $note): ?string
    {
        if ($application->status !== 'awaiting_approval') {
            return 'Send the application for approval first.';
        }
        if ($application->submitted_by === $approver->id) {
            return 'A different staff member must approve: the person who checked it cannot approve it too.';
        }

        $partner = DB::transaction(function () use ($application, $approver, $note): InvestmentPartner {
            $partner = InvestmentPartner::create([
                'key' => Str::slug($application->company_name).'-'.Str::lower(Str::random(4)), 'name' => $application->company_name,
                'driver' => 'manual', 'roles' => $application->roles, 'enabled' => false, 'mode' => 'sandbox',
                'regulator' => $application->regulator, 'licence_number' => $application->licence_number, 'website' => $application->website,
                'contact_email' => $application->contact_email, 'fee_note' => $application->fees, 'notes' => 'Onboarded through application #'.$application->id.'.',
                'sort' => (int) InvestmentPartner::max('sort') + 1,
                'licence_checked_on' => self::checkedOn($application, 'licence'), 'contract_signed_on' => $application->contract_signed_on ?? self::checkedOn($application, 'contract'),
                'contract_expires_on' => $application->contract_expires_on, 'test_passed_at' => now(), 'checks_by' => $approver->id,
            ]);
            $application->update(['status' => 'approved', 'approved_by' => $approver->id, 'approved_at' => now(), 'decision_note' => $note, 'investment_partner_id' => $partner->id]);
            // The applicant's account, if they have one, can use the partner portal.
            $contact = User::where('email', $application->contact_email)->first();
            if ($contact !== null) {
                $partner->users()->syncWithoutDetaching([$contact->id]);
            }

            return $partner;
        });
        app(RecordAuditEvent::class)->handle('partner_application.approved', $application, [], ['partner' => $partner->id]);

        return null;
    }

    public static function reject(PartnerApplication $application, User $staff, string $reason): void
    {
        abort_if($application->status === 'approved', 409);
        $application->update(['status' => 'rejected', 'decision_note' => $reason, 'approved_by' => $staff->id, 'approved_at' => now()]);
        app(RecordAuditEvent::class)->handle('partner_application.rejected', $application, [], ['reason' => $reason]);
    }

    private static function checkedOn(PartnerApplication $application, string $key): ?string
    {
        $at = $application->checks[$key]['at'] ?? null;

        return $at === null ? null : substr($at, 0, 10);
    }
}
