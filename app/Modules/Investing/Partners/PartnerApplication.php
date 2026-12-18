<?php

namespace App\Modules\Investing\Partners;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S22.3 A licensed partner's application to work with the platform.
 *
 * @property int $id
 * @property string $company_name
 * @property string $registration_number
 * @property string|null $regulator
 * @property string|null $licence_number
 * @property list<string> $roles
 * @property string $integration
 * @property string|null $fees
 * @property string|null $website
 * @property string $contact_name
 * @property string $contact_email
 * @property string|null $contact_mobile
 * @property string|null $technical_email
 * @property string|null $message
 * @property string $status
 * @property array<string, array{passed: bool, note: string|null, by: int, by_name: string, at: string}>|null $checks
 * @property int|null $contract_document_id
 * @property Carbon|null $contract_signed_on
 * @property Carbon|null $contract_expires_on
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_for_approval_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $decision_note
 * @property int|null $investment_partner_id
 * @property Carbon $created_at
 * @property-read Document|null $contract
 * @property-read InvestmentPartner|null $partner
 */
class PartnerApplication extends Model
{
    public const STATUSES = [
        'submitted' => 'New', 'in_review' => 'Being checked', 'awaiting_approval' => 'Waiting for a second approval',
        'approved' => 'Approved', 'rejected' => 'Not approved',
    ];

    protected $fillable = [
        'company_name', 'registration_number', 'regulator', 'licence_number', 'roles', 'integration', 'fees', 'website', 'contact_name', 'contact_email',
        'contact_mobile', 'technical_email', 'message', 'status', 'checks', 'contract_document_id', 'contract_signed_on', 'contract_expires_on',
        'submitted_by', 'submitted_for_approval_at', 'approved_by', 'approved_at', 'decision_note', 'investment_partner_id',
    ];

    protected function casts(): array
    {
        return [
            'roles' => 'array', 'checks' => 'array', 'contract_signed_on' => 'date', 'contract_expires_on' => 'date',
            'submitted_for_approval_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'contract_document_id');
    }

    /** @return BelongsTo<InvestmentPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(InvestmentPartner::class, 'investment_partner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
