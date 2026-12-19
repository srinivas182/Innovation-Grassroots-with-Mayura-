<?php

namespace App\Modules\Ecosystem\Sponsors;

use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * S23.2 A sponsor organisation's settings: approve each monthly run or let them through automatically, where
 * statements go, and an optional monthly budget across all the chapters it funds.
 *
 * @property int $id
 * @property int $organisation_id
 * @property bool $auto_approve
 * @property string|null $finance_email
 * @property int|null $monthly_budget
 * @property int|null $updated_by
 * @property string|null $escrow_token S23.3 the sponsor's token with the escrow partner
 */
class SponsorProfile extends Model
{
    protected $fillable = ['organisation_id', 'auto_approve', 'finance_email', 'monthly_budget', 'updated_by'];

    protected function casts(): array
    {
        return ['auto_approve' => 'boolean', 'monthly_budget' => 'integer'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
