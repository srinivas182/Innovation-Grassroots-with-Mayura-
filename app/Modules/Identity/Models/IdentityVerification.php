<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * One identity check: documents, the provider's result and the staff decision.
 *
 * @property int $id
 * @property int $user_id
 * @property string $subject
 * @property VerificationStatus $status
 * @property string|null $provider_reference
 * @property string|null $provider_status
 * @property list<string>|null $provider_reasons
 * @property string|null $applicant_note
 * @property string|null $review_note
 * @property int|null $reviewed_by
 * @property Carbon $submitted_at
 * @property Carbon|null $reviewed_at
 * @property-read User $user
 */
class IdentityVerification extends Model
{
    protected $fillable = [
        'user_id', 'subject', 'status', 'provider_reference', 'provider_status', 'provider_reasons',
        'applicant_note', 'review_note', 'reviewed_by', 'submitted_at', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => VerificationStatus::class,
            'provider_reasons' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
