<?php

namespace App\Modules\Ecosystem\Rewards;

use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S22.4 One chapter's payouts for one month.
 *
 * @property int $id
 * @property int $organisation_id
 * @property-read Organisation|null $sponsor
 * @property int|null $sponsor_organisation_id S23.2
 * @property string $month Y-m
 * @property string $status see STATUSES
 * @property string|null $funding S23.3 escrow or direct
 * @property int|null $checked_by
 * @property Carbon|null $checked_at
 * @property int|null $sponsor_approved_by
 * @property Carbon|null $sponsor_approved_at
 * @property bool $auto_approved
 * @property string|null $declined_reason
 * @property int|null $escrow_partner_id
 * @property string|null $escrow_reference
 * @property string|null $escrow_external_id
 * @property string|null $escrow_state
 * @property string|null $checkout_url
 * @property Carbon|null $funded_at
 * @property int|null $released_by
 * @property Carbon|null $released_at
 * @property int $total
 * @property string|null $sponsor_name
 * @property int $cents_per_point
 * @property int $monthly_cap
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property-read Organisation $organisation
 * @property-read Collection<int, PayoutLine> $lines
 */
class PayoutRun extends Model
{
    /** S23.3 Draft → checked by staff → approved by the sponsor → paid into escrow → released. Direct runs: draft → approved → completed. */
    public const STATUSES = [
        'draft' => 'Draft: staff check it', 'awaiting_sponsor' => 'Waiting for the sponsor\'s approval', 'sponsor_declined' => 'Declined by the sponsor',
        'awaiting_funds' => 'Waiting for the sponsor\'s payment into escrow', 'funded' => 'Paid into escrow: staff release it', 'approved' => 'Approved: being paid',
        'completed' => 'Completed',
    ];

    protected $fillable = ['organisation_id', 'sponsor_organisation_id', 'month', 'status', 'total', 'sponsor_name', 'cents_per_point', 'monthly_cap', 'approved_by', 'approved_at',
        'funding', 'checked_by', 'checked_at', 'sponsor_approved_by', 'sponsor_approved_at', 'auto_approved', 'declined_reason', 'escrow_partner_id', 'escrow_reference',
        'escrow_external_id', 'escrow_state', 'checkout_url', 'funded_at', 'released_by', 'released_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'total' => 'integer', 'checked_at' => 'datetime', 'sponsor_approved_at' => 'datetime', 'auto_approved' => 'boolean',
            'funded_at' => 'datetime', 'released_at' => 'datetime'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'sponsor_organisation_id');
    }

    /** @return HasMany<PayoutLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayoutLine::class);
    }

    public function label(): string
    {
        return Carbon::createFromFormat('!Y-m', $this->month)?->format('F Y') ?? $this->month;
    }
}
