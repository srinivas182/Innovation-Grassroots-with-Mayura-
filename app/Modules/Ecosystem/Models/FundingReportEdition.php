<?php

namespace App\Modules\Ecosystem\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S7-D2 A published quarter of the SA Startup Funding Report. The figures are frozen when
 * staff publish, so the edition does not change afterwards.
 *
 * @property int $id
 * @property string $quarter
 * @property string|null $commentary
 * @property array<string, mixed> $data
 * @property int|null $published_by
 * @property Carbon $published_at
 */
class FundingReportEdition extends Model
{
    protected $fillable = ['quarter', 'commentary', 'data', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'published_at' => 'datetime'];
    }
}
