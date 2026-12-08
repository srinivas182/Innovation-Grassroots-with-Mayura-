<?php

namespace App\Modules\Investing\Milestones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One stage of a milestone plan (S15). Milestone 1 is always "Round verified".
 *
 * @property int $id
 * @property int $milestone_plan_id
 * @property int $position
 * @property string $title
 * @property string $evidence_required
 * @property string $percent
 * @property Carbon|null $due_on
 * @property string $status
 * @property bool $extended
 * @property-read MilestonePlan $plan
 */
class Milestone extends Model
{
    public const STATUSES = [
        'pending' => 'Not yet due', 'submitted' => 'Evidence submitted', 'recommended' => 'Recommended by the mentor', 'rejected' => 'Not approved',
        'appealed' => 'Appealed', 'approved' => 'Approved', 'released' => 'Released', 'voting' => 'Investors voting', 'refunded' => 'Refunded',
    ];

    protected $fillable = ['milestone_plan_id', 'position', 'title', 'evidence_required', 'percent', 'due_on', 'status', 'extended'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'extended' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<MilestonePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MilestonePlan::class, 'milestone_plan_id');
    }

    /** This milestone's share of an amount, in whole rand. */
    public function shareOf(int $amount): int
    {
        return (int) round($amount * (float) $this->percent / 100);
    }
}
