<?php

namespace App\Modules\Ecosystem\Rewards;

use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * S22.4 A chapter's reward settings, funded by its institution or a sponsor.
 *
 * @property int $id
 * @property int $organisation_id
 * @property-read Organisation|null $sponsor
 * @property-read Organisation $chapter
 * @property int|null $sponsor_organisation_id S23.2 a sponsor organisation that sets the rate and cap and sees the ambassadors
 * @property bool $enabled
 * @property string|null $sponsor_name
 * @property string|null $sponsor_email
 * @property int $cents_per_point
 * @property int $monthly_cap rand per ambassador per month
 * @property string $default_method
 */
class ChapterReward extends Model
{
    public const METHODS = ['airtime' => 'Airtime', 'data' => 'Data bundle', 'eft' => 'Bank transfer (EFT)'];

    protected $fillable = ['organisation_id', 'sponsor_organisation_id', 'enabled', 'sponsor_name', 'sponsor_email', 'cents_per_point', 'monthly_cap', 'default_method', 'updated_by'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'cents_per_point' => 'integer', 'monthly_cap' => 'integer'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'sponsor_organisation_id');
    }
}
