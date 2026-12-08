<?php

namespace App\Modules\Investing\Milestones;

use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A venture's plan for releasing escrow money in stages (S15).
 *
 * @property int $id
 * @property int $venture_id
 * @property string $status draft, published or ended
 * @property Carbon|null $published_at
 * @property Carbon|null $ended_at
 * @property string|null $end_reason
 * @property-read Venture $venture
 */
class MilestonePlan extends Model
{
    protected $fillable = ['venture_id', 'status', 'published_at', 'ended_at', 'end_reason'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return HasMany<Milestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('position');
    }
}
