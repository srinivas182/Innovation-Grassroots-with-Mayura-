<?php

namespace App\Modules\Learning\Support;

use App\Models\User;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Models\Certificate;

/** Questions other modules ask about a person's learning. */
final class LearningRecord
{
    /** Mentor applications (S3-B2) require a Foundation-track certificate. */
    public static function hasFoundationCertificate(User $user): bool
    {
        return Certificate::where('user_id', $user->id)
            ->whereHas('course', fn ($q) => $q->where('track', CourseTrack::Foundation->value))
            ->exists();
    }
}
