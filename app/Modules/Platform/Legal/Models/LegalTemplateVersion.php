<?php

namespace App\Modules\Platform\Legal\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Every edit makes a new version; documents keep the version they were made from.
 *
 * @property int $id
 * @property int $legal_template_id
 * @property int $version
 * @property string $body
 * @property int|null $created_by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon $created_at
 * @property-read LegalTemplate $template
 * @property-read User|null $reviewer
 */
class LegalTemplateVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['legal_template_id', 'version', 'body', 'created_by', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function isReviewed(): bool
    {
        return $this->reviewed_at !== null;
    }

    /** @return BelongsTo<LegalTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(LegalTemplate::class, 'legal_template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
