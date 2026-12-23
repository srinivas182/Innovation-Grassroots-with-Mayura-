<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S30 A team's request for money from its mentor. The mentor pays outside the platform and uploads proof; nothing here
 * moves money.
 *
 * @property int $id
 * @property int $team_id
 * @property int $mentor_id
 * @property int $requested_by
 * @property string $category
 * @property int $amount
 * @property string $purpose
 * @property string $payee
 * @property string|null $supplier_name
 * @property array{bank: string, holder: string, account: string, branch: string}|null $bank_details
 * @property string|null $invoice_path
 * @property string $status
 * @property string|null $decision_note
 * @property Carbon|null $paid_on
 * @property string|null $payment_reference
 * @property string|null $proof_path
 * @property Carbon|null $decided_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $received_at
 * @property string|null $problem_note
 * @property int|null $mentor_investment_id
 * @property int|null $mentor_fund_id
 * @property Carbon|null $created_at
 * @property-read Team $team
 * @property-read User $mentor
 * @property-read User $requester
 */
class MoneyRequest extends Model
{
    protected $table = 'mentor_money_requests';

    public const STATUSES = [
        'requested' => 'Waiting for the mentor', 'approved' => 'Approved: mentor to pay', 'declined' => 'Declined',
        'paid' => 'Paid: team to confirm', 'received' => 'Received', 'problem' => 'Team says not received', 'cancelled' => 'Cancelled',
    ];

    public const PAYEES = ['supplier' => 'The supplier on the invoice', 'student' => 'The student (team lead)'];

    protected $fillable = ['team_id', 'mentor_id', 'requested_by', 'category', 'amount', 'purpose', 'payee', 'supplier_name', 'bank_details', 'invoice_path',
        'status', 'decision_note', 'paid_on', 'payment_reference', 'proof_path', 'decided_at', 'paid_at', 'received_at', 'problem_note', 'mentor_investment_id', 'mentor_fund_id'];

    protected function casts(): array
    {
        // Bank details are encrypted at rest and shown in full only to the mentor who pays.
        return ['bank_details' => 'encrypted:array', 'paid_on' => 'date', 'decided_at' => 'datetime', 'paid_at' => 'datetime', 'received_at' => 'datetime', 'amount' => 'integer'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** "•••• 4521": what everyone but the paying mentor sees. */
    public function maskedAccount(): ?string
    {
        $account = $this->bank_details['account'] ?? null;

        return $account === null ? null : '•••• '.substr($account, -4);
    }
}
