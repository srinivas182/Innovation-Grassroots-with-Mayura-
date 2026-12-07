<?php

namespace App\Modules\Platform\Ai;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One AI call: what was asked, what the model drafted, and what a person approved.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $purpose
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $system_prompt
 * @property string $input
 * @property string $output
 * @property string|null $final_output
 * @property string $driver
 * @property string $model
 * @property string $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 */
class AiInteraction extends Model
{
    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const DISCARDED = 'discarded';

    protected $fillable = [
        'user_id', 'purpose', 'subject_type', 'subject_id', 'system_prompt', 'input', 'output',
        'final_output', 'driver', 'model', 'status', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
