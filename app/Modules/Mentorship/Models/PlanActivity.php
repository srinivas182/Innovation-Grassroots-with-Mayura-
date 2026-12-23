<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S41b One line of the workspace activity feed: who did what, when.
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $user_id
 * @property string $text
 * @property int|null $plan_milestone_id
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class PlanActivity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['team_id', 'user_id', 'text', 'plan_milestone_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
