<?php

namespace App\Modules\Investing\Milestones;

use Illuminate\Database\Eloquent\Model;

/**
 * S15.3 One investor's vote on a missed milestone, weighted by their money still in escrow.
 *
 * @property int $id
 * @property int $milestone_id
 * @property int $user_id
 * @property int $ballot
 * @property string $choice extend or refund
 * @property int $weight
 */
class MilestoneVote extends Model
{
    protected $fillable = ['milestone_id', 'user_id', 'ballot', 'choice', 'weight'];

    protected function casts(): array
    {
        return ['ballot' => 'integer', 'weight' => 'integer'];
    }
}
