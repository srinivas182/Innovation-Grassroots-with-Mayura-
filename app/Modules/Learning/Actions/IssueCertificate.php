<?php

namespace App\Modules\Learning\Actions;

use App\Models\User;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Support\Str;

/** Issues one certificate per person per course, with a short public verification code. */
class IssueCertificate
{
    public function handle(User $user, Course $course): Certificate
    {
        $existing = Certificate::where('user_id', $user->id)->where('course_id', $course->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        do {
            $code = 'GE-'.Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        } while (Certificate::where('code', $code)->exists());

        $certificate = Certificate::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'code' => $code,
            // QA E2E-11 The certificate carries the date the course was finished, the same date the dashboard shows.
            'issued_at' => Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->value('completed_at') ?? now(),
        ]);

        app(RecordAuditEvent::class)->handle('learning.certificate_issued', $certificate, [], ['course' => $course->slug]);
        // S37 Other modules react to a finished course (a mentor's onboarding lists them for students).
        event('learning.certificate_issued', [$certificate]);

        return $certificate;
    }
}
