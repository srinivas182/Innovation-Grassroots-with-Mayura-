<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\Certificate;
use Inertia\Inertia;
use Inertia\Response;

/** Public certificate check (ST-04): name, course and date only. */
class CertificateController extends Controller
{
    public function __invoke(string $code): Response
    {
        $certificate = Certificate::with(['user:id,name', 'course:id,title'])->where('code', strtoupper($code))->first();

        return Inertia::render('learning/certificate', [
            'code' => strtoupper($code),
            'certificate' => $certificate === null ? null : [
                'name' => $certificate->user->name,
                'course' => $certificate->course->title,
                'issuedAt' => $certificate->issued_at->toFormattedDateString(),
            ],
        ]);
    }
}
