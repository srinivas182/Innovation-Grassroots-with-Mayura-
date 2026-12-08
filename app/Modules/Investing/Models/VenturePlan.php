<?php

namespace App\Modules\Investing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S7-C1 The founders' plan after funding: one target per month and metric.
 *
 * @property int $id
 * @property int $venture_id
 * @property Carbon $period
 * @property string $metric
 * @property int $target
 * @property Carbon|null $gap_alerted_at
 */
class VenturePlan extends Model
{
    protected $fillable = ['venture_id', 'period', 'metric', 'target', 'gap_alerted_at'];

    protected function casts(): array
    {
        return ['period' => 'date', 'target' => 'integer', 'gap_alerted_at' => 'datetime'];
    }
}
