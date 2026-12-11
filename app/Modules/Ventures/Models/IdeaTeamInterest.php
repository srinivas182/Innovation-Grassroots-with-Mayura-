<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * S19.4 Someone who would like to build an idea with its innovator: as a co-founder, or as a
 * mentor (often a builder who invests in the prototype).
 *
 * @property int $id
 * @property int $idea_id
 * @property int $user_id
 * @property string $role
 * @property string $message
 * @property string $status
 */
class IdeaTeamInterest extends Model
{
    public const ROLES = ['cofounder' => 'Co-founder', 'mentor' => 'Mentor or builder'];

    protected $fillable = ['idea_id', 'user_id', 'role', 'message', 'status'];

    /** @return BelongsTo<Idea, $this> */
    public function idea(): BelongsTo
    {
        return $this->belongsTo(Idea::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
