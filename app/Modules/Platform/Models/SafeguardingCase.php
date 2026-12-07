<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reported concern or automatically flagged message. Staff review these first.
 *
 * @property int $id
 * @property int|null $reporter_id
 * @property int|null $message_id
 * @property int|null $conversation_id
 * @property string $source
 * @property string $reason
 * @property string|null $details
 * @property bool $involves_minor
 * @property string $status
 * @property string|null $resolution
 * @property Carbon $created_at
 * @property Carbon|null $resolved_at
 * @property-read User|null $reporter
 * @property-read Message|null $message
 */
class SafeguardingCase extends Model
{
    public const TARGET_HOURS = 24;

    public const REASONS = ['contact_sharing', 'harassment', 'inappropriate', 'grooming_concern', 'scam', 'spam', 'other'];

    protected $fillable = ['reporter_id', 'message_id', 'conversation_id', 'source', 'reason', 'details', 'involves_minor', 'status', 'resolution', 'handled_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['involves_minor' => 'boolean', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class)->withTrashed();
    }
}
