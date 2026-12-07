<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Feedback on a file or a goal.
 *
 * @property int $id
 * @property int $team_id
 * @property int $author_id
 * @property int|null $document_id
 * @property int|null $team_goal_id
 * @property string $body
 * @property Carbon $created_at
 * @property-read User $author
 */
class WorkspaceFeedback extends Model
{
    protected $fillable = ['team_id', 'author_id', 'document_id', 'team_goal_id', 'body'];

    protected $table = 'workspace_feedback';

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
