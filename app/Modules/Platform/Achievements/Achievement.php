<?php

namespace App\Modules\Platform\Achievements;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S22.5 A verifiable certificate for a process output (not a course): anyone can check its code at /certificates/{code}.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $code
 * @property string $title
 * @property string|null $subject_name
 * @property string $issuer
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property Carbon $issued_at
 * @property Carbon|null $revoked_at
 * @property-read User $user
 */
class Achievement extends Model
{
    public const TYPES = [
        'mentor_accreditation' => 'Accredited mentor',
        'pilot_completion' => 'Pilot completed',
        'challenge_winner' => 'Challenge winner',
        'challenge_shortlist' => 'Challenge shortlist',
        'programme_completion' => 'Programme completed',
        // S47 The learner–mentor journey (minutes 23 Dec 2026).
        'profile_complete' => 'Profile completed',
        'mentorship_accepted' => 'Mentorship accepted',
        'milestone_done' => 'Milestone completed',
        'prototype_complete' => 'Prototype completed',
        'venture_builder' => 'Moved to Venture Builder',
    ];

    protected $fillable = ['user_id', 'type', 'code', 'title', 'subject_name', 'issuer', 'subject_type', 'subject_id', 'issued_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
