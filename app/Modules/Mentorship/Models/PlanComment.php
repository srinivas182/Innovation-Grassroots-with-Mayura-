<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S41b A comment on a milestone card, with an optional file, photo or voice note kept as a team document.
 *
 * @property int $id
 * @property int $plan_milestone_id
 * @property int $user_id
 * @property string|null $body
 * @property int|null $document_id
 * @property Carbon $created_at
 * @property-read User $author
 * @property-read Document|null $document
 */
class PlanComment extends Model
{
    protected $fillable = ['plan_milestone_id', 'user_id', 'body', 'document_id'];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
