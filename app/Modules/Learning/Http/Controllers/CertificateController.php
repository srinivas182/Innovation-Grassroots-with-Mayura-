<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Platform\Achievements\Achievement;
use Inertia\Inertia;
use Inertia\Response;

/** Public certificate check (ST-04): name, course or achievement, issuer and date only. */
class CertificateController extends Controller
{
    public function __invoke(string $code): Response
    {
        $code = strtoupper($code);
        $certificate = Certificate::with(['user:id,name', 'course:id,title'])->where('code', $code)->first();
        if ($certificate !== null) {
            return Inertia::render('learning/certificate', ['code' => $code, 'certificate' => [
                'name' => $certificate->user->name, 'course' => $certificate->course->title, 'issuedAt' => $certificate->issued_at->toFormattedDateString(),
                'kind' => 'Course certificate', 'issuer' => 'Grassroots Enterprise Learning Academy', 'subject' => null, 'revoked' => false,
            ]]);
        }
        // S22.5 Process certificates: mentor accreditation, pilots, challenges and programmes.
        $achievement = Achievement::with('user:id,name')->where('code', $code)->first();

        return Inertia::render('learning/certificate', ['code' => $code, 'certificate' => $achievement === null ? null : [
            'name' => $achievement->user->name, 'course' => $achievement->title, 'issuedAt' => $achievement->issued_at->toFormattedDateString(),
            'kind' => Achievement::TYPES[$achievement->type] ?? 'Certificate', 'issuer' => $achievement->issuer, 'subject' => $achievement->subject_name,
            'revoked' => $achievement->revoked_at !== null,
        ]]);
    }
}
