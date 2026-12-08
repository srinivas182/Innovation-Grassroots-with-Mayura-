<?php

namespace App\Modules\Investing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * S9-C1 One member's vote on a proposal.
 *
 * @property int $id
 * @property int $investment_club_proposal_id
 * @property int $user_id
 * @property string $vote
 */
class ClubVote extends Model
{
    protected $table = 'investment_club_votes';

    protected $fillable = ['investment_club_proposal_id', 'user_id', 'vote'];
}
