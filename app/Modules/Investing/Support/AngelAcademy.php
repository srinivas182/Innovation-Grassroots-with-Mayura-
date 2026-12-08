<?php

namespace App\Modules\Investing\Support;

use App\Models\User;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;

/** S8-B1 The Angel Investor Academy certificate, shown on investor profiles (decision 4: optional). */
class AngelAcademy
{
    public const SLUG = 'angel-investor-academy';

    /** @return array{code: string, url: string, issuedOn: string}|null */
    public static function certificate(User $user): ?array
    {
        $certificate = Certificate::where('user_id', $user->id)->whereIn('course_id', Course::where('slug', self::SLUG)->select('id'))->latest('issued_at')->first();

        return $certificate === null ? null : [
            'code' => $certificate->code, 'url' => route('learning.certificates.verify', $certificate->code), 'issuedOn' => $certificate->issued_at->toFormattedDateString(),
        ];
    }

    public static function courseUrl(): ?string
    {
        return Course::published()->where('slug', self::SLUG)->exists() ? '/learn/courses/'.self::SLUG : null;
    }
}
