<?php

namespace App\Modules\Ecosystem\Models;

use App\Modules\Platform\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * S8-A1 A platform target for one impact figure in a year ("2027") or quarter ("2027-q1"),
 * optionally for one province or sector.
 *
 * @property int $id
 * @property string $metric
 * @property string $period
 * @property string|null $province
 * @property string|null $sector
 * @property int $target
 * @property bool $public
 * @property int|null $created_by
 */
class PlatformGoal extends Model
{
    use Auditable;

    protected $fillable = ['metric', 'period', 'province', 'sector', 'target', 'public', 'created_by'];

    protected function casts(): array
    {
        return ['target' => 'integer', 'public' => 'boolean'];
    }
}
