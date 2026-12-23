<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * S26 Part B A person's "Verified member" check. One per person; covers every role they hold that needs it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $role
 * @property string $status
 * @property Carbon|null $criminal_consent_at
 * @property string|null $criminal_result
 * @property string|null $criminal_reference
 * @property string|null $criminal_note
 * @property int|null $criminal_checked_by
 * @property Carbon|null $criminal_checked_at
 * @property int|null $criminal_document_id
 * @property string|null $criminal_provider
 * @property Carbon|null $submitted_at
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon $created_at
 * @property-read User $user
 */
class MemberCheck extends Model
{
    public const IN_PROGRESS = 'in_progress';

    public const SUBMITTED = 'submitted';

    public const MORE_INFO = 'more_info';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUS_LABELS = [
        self::IN_PROGRESS => 'Not sent yet', self::SUBMITTED => 'Waiting for HQ', self::MORE_INFO => 'HQ asked for more',
        self::APPROVED => 'Verified', self::REJECTED => 'Not approved',
    ];

    /** Criminal record check results staff can record. */
    public const CRIMINAL = ['clear' => 'No record found', 'record' => 'Record found'];

    protected $fillable = [
        'user_id', 'role', 'status', 'criminal_consent_at', 'criminal_result', 'criminal_reference', 'criminal_note', 'criminal_checked_by',
        'criminal_checked_at', 'criminal_document_id', 'criminal_provider', 'submitted_at', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return ['criminal_consent_at' => 'datetime', 'criminal_checked_at' => 'datetime', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphMany<Document, $this> Registration documents for organisations and service providers, and a police clearance if the person has one. */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** @return HasMany<MemberCheckRemark, $this> S28 Staff remarks, step by step. */
    public function remarks(): HasMany
    {
        return $this->hasMany(MemberCheckRemark::class);
    }
}
