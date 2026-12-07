<?php

namespace App\Modules\Ecosystem\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A cohort target. Progress rolls up automatically from the team goals with the same metric.
 *
 * @property int $id
 * @property int $cohort_id
 * @property string $title
 * @property string $metric
 * @property string $target
 * @property Carbon|null $due_on
 */
class CohortGoal extends Model
{
    protected $fillable = ['cohort_id', 'title', 'metric', 'target', 'due_on'];

    protected function casts(): array
    {
        return ['target' => 'decimal:2', 'due_on' => 'date'];
    }
}
