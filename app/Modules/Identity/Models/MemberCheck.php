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
 * @property string|null $criminal_id_number
 * @property string|null $criminal_status
 * @property Carbon|null $criminal_ordered_at
 * @property string|null $criminal_payment_url
 * @property Carbon|null $criminal_next_due_on
 * @property Carbon|null $criminal_hold_at
 * @property array<string, mixed>|null $criminal_raw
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

    /** S52 Where an automatic (provider) check is up to. */
    public const SCREENING = [
        'awaiting_capture' => 'Waiting for fingerprints', 'ready' => 'Fingerprints on file, ready to check', 'ordered' => 'Check requested, waiting for the result',
        'needs_review' => 'Result needs HQ to read it', 'done' => 'Result received', 'failed' => 'The provider could not be reached',
    ];

    /** S52 Never sent to a page or an export by accident: the ID number and the provider's raw report. */
    protected $hidden = ['criminal_id_number', 'criminal_raw'];

    protected $fillable = [
        'user_id', 'role', 'status', 'criminal_consent_at', 'criminal_result', 'criminal_reference', 'criminal_note', 'criminal_checked_by',
        'criminal_checked_at', 'criminal_document_id', 'criminal_provider', 'criminal_id_number', 'criminal_status', 'criminal_ordered_at',
        'criminal_payment_url', 'criminal_next_due_on', 'criminal_hold_at', 'criminal_raw', 'submitted_at', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return ['criminal_consent_at' => 'datetime', 'criminal_checked_at' => 'datetime', 'criminal_id_number' => 'encrypted', 'criminal_ordered_at' => 'datetime',
            'criminal_next_due_on' => 'date', 'criminal_hold_at' => 'datetime', 'criminal_raw' => 'array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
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
