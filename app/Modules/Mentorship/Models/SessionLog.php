<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The mentor's record of a session: notes and a summary the team can read.
 *
 * @property int $id
 * @property int $meeting_id
 * @property int $team_id
 * @property int $mentor_id
 * @property string|null $notes
 * @property string|null $summary
 * @property Carbon|null $updated_at
 */
class SessionLog extends Model
{
    protected $fillable = ['meeting_id', 'team_id', 'mentor_id', 'notes', 'summary'];
}
