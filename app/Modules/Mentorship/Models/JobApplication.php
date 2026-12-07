<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $venture_job_id
 * @property int $user_id
 * @property string $note
 * @property int|null $cv_document_id
 * @property string $stage
 * @property Carbon|null $hire_confirmed_by_venture_at
 * @property Carbon|null $hire_confirmed_by_person_at
 * @property Carbon|null $starts_on
 * @property Carbon|null $created_at
 * @property-read VentureJob $job
 * @property-read User $user
 * @property-read Document|null $cv
 */
class JobApplication extends Model
{
    public const STAGES = ['applied' => 'Applied', 'shortlisted' => 'Shortlisted', 'interview' => 'Interview', 'offered' => 'Offered', 'hired' => 'Hired', 'not_selected' => 'Not selected'];

    protected $fillable = ['venture_job_id', 'user_id', 'note', 'cv_document_id', 'stage', 'hire_confirmed_by_venture_at', 'hire_confirmed_by_person_at', 'starts_on'];

    protected function casts(): array
    {
        return ['hire_confirmed_by_venture_at' => 'datetime', 'hire_confirmed_by_person_at' => 'datetime', 'starts_on' => 'date'];
    }

    /** ★ A hire counts as a job created only when both sides confirmed it. */
    public function isConfirmedHire(): bool
    {
        return $this->stage === 'hired' && $this->hire_confirmed_by_venture_at !== null && $this->hire_confirmed_by_person_at !== null;
    }

    /** @param Builder<JobApplication> $query */
    public function scopeConfirmedHires(Builder $query): void
    {
        $query->where('stage', 'hired')->whereNotNull('hire_confirmed_by_venture_at')->whereNotNull('hire_confirmed_by_person_at');
    }

    /** @return BelongsTo<VentureJob, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(VentureJob::class, 'venture_job_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function cv(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'cv_document_id');
    }
}
