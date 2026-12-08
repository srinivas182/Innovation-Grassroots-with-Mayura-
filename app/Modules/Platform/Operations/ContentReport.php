<?php

namespace App\Modules\Platform\Operations;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone reported a piece of content (S7-A1). Messages go to safeguarding cases instead.
 *
 * @property int $id
 * @property string $content_type
 * @property int $content_id
 * @property int|null $reporter_id
 * @property string $reason
 * @property string|null $details
 * @property string $status
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property string|null $decision_note
 * @property Carbon|null $created_at
 * @property-read User|null $reporter
 */
class ContentReport extends Model
{
    public const REASONS = ['spam' => 'Spam or advertising', 'misleading' => 'Misleading or false', 'offensive' => 'Offensive or abusive',
        'personal_data' => 'Shares personal information', 'scam' => 'Looks like a scam', 'other' => 'Something else'];

    public const TARGET_HOURS = 48;

    protected $fillable = ['content_type', 'content_id', 'reporter_id', 'reason', 'details', 'status', 'handled_by', 'handled_at', 'decision_note'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
