<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $status
 * @property string $motivation
 * @property string $experience
 * @property int $years_experience
 * @property list<string> $expertise
 * @property list<string> $sectors
 * @property string|null $linkedin_url
 * @property Carbon $background_check_consent_at
 * @property string $background_check
 * @property string|null $decision_note
 * @property Carbon $submitted_at
 * @property Carbon|null $decided_at
 * @property-read User $user
 */
class MentorApplication extends Model
{
    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'user_id', 'status', 'motivation', 'experience', 'years_experience', 'expertise', 'sectors', 'linkedin_url',
        'background_check_consent_at', 'background_check', 'decision_note', 'decided_by', 'submitted_at', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'expertise' => 'array', 'sectors' => 'array', 'background_check_consent_at' => 'datetime',
            'submitted_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MentorReference, $this> */
    public function references(): HasMany
    {
        return $this->hasMany(MentorReference::class);
    }
}
