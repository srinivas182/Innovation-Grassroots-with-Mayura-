<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int $mentor_id
 * @property string $status
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property int|null $mentorship_request_id
 * @property int|null $acceptance_document_id
 * @property-read Team $team
 * @property-read User $mentor
 */
class Mentorship extends Model
{
    protected $fillable = ['team_id', 'mentor_id', 'mentorship_request_id', 'status', 'started_at', 'ended_at', 'acceptance_document_id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
