<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An action agreed in a session. Open actions carry into every next agenda until done.
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $meeting_id
 * @property string $title
 * @property int|null $owner_id
 * @property Carbon|null $due_on
 * @property Carbon|null $done_at
 * @property Carbon $created_at
 * @property-read User|null $owner
 */
class SessionAction extends Model
{
    protected $fillable = ['team_id', 'meeting_id', 'title', 'owner_id', 'due_on', 'done_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
