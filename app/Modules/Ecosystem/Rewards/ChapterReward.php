<?php

namespace App\Modules\Ecosystem\Rewards;

use Illuminate\Database\Eloquent\Model;

/**
 * S22.4 A chapter's reward settings, funded by its institution or a sponsor.
 *
 * @property int $id
 * @property int $organisation_id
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

    protected $fillable = ['organisation_id', 'enabled', 'sponsor_name', 'sponsor_email', 'cents_per_point', 'monthly_cap', 'default_method', 'updated_by'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'cents_per_point' => 'integer', 'monthly_cap' => 'integer'];
    }
}
