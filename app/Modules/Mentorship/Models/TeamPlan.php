<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S41b A team's plan as a whole: agreed when the team and the mentor have both signed. A change to the milestones after
 * signing raises the version and clears both signatures, so what is signed is always what is on the board.
 *
 * @property int $id
 * @property int $team_id
 * @property int $version
 * @property int|null $team_signed_by
 * @property Carbon|null $team_signed_at
 * @property int|null $mentor_signed_by
 * @property Carbon|null $mentor_signed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TeamPlan extends Model
{
    protected $fillable = ['team_id', 'version', 'team_signed_by', 'team_signed_at', 'mentor_signed_by', 'mentor_signed_at'];

    protected function casts(): array
    {
        return ['team_signed_at' => 'datetime', 'mentor_signed_at' => 'datetime', 'version' => 'integer'];
    }

    public function agreed(): bool
    {
        return $this->team_signed_at !== null && $this->mentor_signed_at !== null;
    }
}
