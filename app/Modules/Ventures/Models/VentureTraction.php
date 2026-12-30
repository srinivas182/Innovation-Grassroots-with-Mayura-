<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S60 One month of a venture's commercial results, reported by the founders (self-reported; totals feed the impact page).
 *
 * @property int $id
 * @property int $venture_id
 * @property Carbon $month first day of the month
 * @property int $customers
 * @property int $revenue rand
 * @property int $jobs
 * @property string|null $note
 * @property int|null $reported_by
 */
class VentureTraction extends Model
{
    protected $table = 'venture_traction';

    protected $fillable = ['venture_id', 'month', 'customers', 'revenue', 'jobs', 'note', 'reported_by'];

    protected function casts(): array
    {
        return ['month' => 'date'];
    }
}
