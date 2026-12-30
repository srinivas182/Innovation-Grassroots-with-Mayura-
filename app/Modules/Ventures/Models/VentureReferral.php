<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S60 Referral support: the venture asks HQ for an introduction to a partner; HQ refers it and records how it went.
 *
 * @property int $id
 * @property int $venture_id
 * @property string $kind
 * @property string $need
 * @property string|null $partner_name
 * @property string|null $partner_contact
 * @property string $status requested|referred|helped|closed
 * @property string|null $hq_note
 * @property string|null $outcome
 * @property int|null $requested_by
 * @property int|null $handled_by
 * @property Carbon|null $referred_at
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read Venture $venture
 */
class VentureReferral extends Model
{
    public const KINDS = [
        'banking' => 'Bank account or business finance', 'legal' => 'Lawyer or contracts', 'accounting' => 'Accountant, tax or SARS',
        'ip' => 'Patent, trade mark or design', 'funding' => 'Development finance (SEFA, NEF, IDC, NYDA)', 'training' => 'Training or a SETA programme',
        'market' => 'A buyer, distributor or retailer', 'other' => 'Something else',
    ];

    public const STATUSES = ['requested' => 'Asked HQ', 'referred' => 'Referred to a partner', 'helped' => 'Helped', 'closed' => 'Closed'];

    protected $fillable = ['venture_id', 'kind', 'need', 'partner_name', 'partner_contact', 'status', 'hq_note', 'outcome', 'requested_by', 'handled_by', 'referred_at', 'closed_at'];

    protected function casts(): array
    {
        return ['referred_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
