<?php

namespace App\Modules\Investing\Models;

use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S7-C1 A funded venture's monthly update. Amounts are whole rand.
 *
 * @property int $id
 * @property int $venture_id
 * @property Carbon $period
 * @property int $revenue
 * @property int $customers
 * @property int $jobs
 * @property int $cash
 * @property string $highlights
 * @property string|null $asks
 * @property int|null $submitted_by
 * @property Carbon $submitted_at
 * @property-read Venture $venture
 */
class VentureUpdate extends Model
{
    public const METRICS = ['revenue' => 'Revenue (R)', 'customers' => 'Customers', 'jobs' => 'Jobs'];

    protected $fillable = ['venture_id', 'period', 'revenue', 'customers', 'jobs', 'cash', 'highlights', 'asks', 'submitted_by', 'submitted_at'];

    protected function casts(): array
    {
        return ['period' => 'date', 'submitted_at' => 'datetime', 'revenue' => 'integer', 'customers' => 'integer', 'jobs' => 'integer', 'cash' => 'integer'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    public function onTime(): bool
    {
        return $this->submitted_at->lte(Updates::due($this->period));
    }
}
