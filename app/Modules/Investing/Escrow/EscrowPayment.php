<?php

namespace App\Modules\Investing\Escrow;

use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Partners\InvestmentPartner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An investor's money for one commitment, held by the escrow partner (S12.2).
 *
 * @property int $id
 * @property int $commitment_id
 * @property int $partner_id
 * @property string $reference
 * @property int $amount
 * @property int $fee the escrow partner's fee, paid by the venture
 * @property string $success_fee_percent
 * @property int $success_fee the platform's success fee, paid by the venture
 * @property int|null $success_fee_invoice_id
 * @property string $status
 * @property string|null $external_id
 * @property string|null $allocation_id
 * @property string|null $buyer_token
 * @property array<string, string>|null $allocation_ids milestone id => TradeSafe allocation id (S15)
 * @property string|null $partner_state
 * @property string|null $note
 * @property Carbon|null $paid_at
 * @property Carbon|null $released_at
 * @property Carbon|null $refunded_at
 * @property Carbon|null $reconciled_at
 * @property string|null $mismatch where the partner and the platform disagree (S13.3)
 * @property int|null $milestone_plan_id the plan the investor committed under (S15.2)
 * @property Carbon $created_at
 * @property-read Commitment $commitment
 * @property-read InvestmentPartner $partner
 * @property-read Collection<int, EscrowRelease> $releases
 */
class EscrowPayment extends Model
{
    public const STATUSES = [
        'setup_failed' => 'Could not be set up with the partner',
        'awaiting_payment' => 'Waiting for payment',
        'funds_received' => 'In escrow',
        'release_due' => 'Release to the venture due',
        'partly_released' => 'Partly released (milestones)',
        'released' => 'Released to the venture',
        'refund_due' => 'Refund due',
        'refunded' => 'Refunded',
        'cancelled' => 'Cancelled before payment',
    ];

    /** Money is with the partner in these states. */
    public const HELD = ['funds_received', 'release_due', 'partly_released', 'refund_due'];

    protected $fillable = ['commitment_id', 'partner_id', 'reference', 'amount', 'fee', 'status', 'external_id', 'allocation_id', 'buyer_token', 'partner_state', 'note', 'paid_at', 'released_at', 'refunded_at', 'success_fee_percent', 'success_fee', 'success_fee_invoice_id', 'reconciled_at', 'mismatch', 'allocation_ids', 'milestone_plan_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'fee' => 'integer', 'success_fee' => 'integer', 'paid_at' => 'datetime', 'released_at' => 'datetime', 'refunded_at' => 'datetime', 'reconciled_at' => 'datetime', 'allocation_ids' => 'array'];
    }

    /** What the venture receives: the amount less the partner's fee and the success fee (decision 2). */
    public function net(): int
    {
        return max(0, $this->amount - $this->fee - $this->success_fee);
    }

    /** @return BelongsTo<Commitment, $this> */
    public function commitment(): BelongsTo
    {
        return $this->belongsTo(Commitment::class);
    }

    /** @return BelongsTo<InvestmentPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(InvestmentPartner::class, 'partner_id');
    }

    /** @return HasMany<EscrowRelease, $this> */
    public function releases(): HasMany
    {
        return $this->hasMany(EscrowRelease::class);
    }

    /** Rand paid out to the venture so far: the whole amount once released, or (S15.2) the parts released. */
    public function releasedAmount(): int
    {
        if ($this->milestone_plan_id === null) {
            return $this->status === 'released' ? $this->amount : 0;
        }

        return (int) $this->releases->where('kind', 'release')->where('status', 'done')->sum('amount');
    }

    /** The share of the partner's fee and the success fee that goes with what was released. */
    public function releasedShare(int $of): int
    {
        return $this->amount === 0 ? 0 : (int) round($of * $this->releasedAmount() / $this->amount);
    }
}
