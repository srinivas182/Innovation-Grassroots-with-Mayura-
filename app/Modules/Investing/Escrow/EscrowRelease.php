<?php

namespace App\Modules\Investing\Escrow;

use App\Modules\Investing\Milestones\Milestone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S15.2 One part of an escrow payment released to the venture for a milestone, or (S15.3)
 * refunded to the investor when the plan ends. "due" until the partner has done it.
 *
 * @property int $id
 * @property int $escrow_payment_id
 * @property int|null $milestone_id
 * @property string $kind release or refund
 * @property int $amount
 * @property int $success_fee
 * @property int|null $success_fee_invoice_id
 * @property string $status due or done
 * @property string|null $note
 * @property int|null $recorded_by
 * @property Carbon|null $done_at
 * @property-read EscrowPayment $payment
 * @property-read Milestone|null $milestone
 */
class EscrowRelease extends Model
{
    protected $fillable = ['escrow_payment_id', 'milestone_id', 'kind', 'amount', 'success_fee', 'success_fee_invoice_id', 'status', 'note', 'recorded_by', 'done_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'success_fee' => 'integer', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<EscrowPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(EscrowPayment::class, 'escrow_payment_id');
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }
}
