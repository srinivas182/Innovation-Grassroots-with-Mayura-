<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use FPDF;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * S47 The acceptance certificate (minutes 23 Dec, point 5): made when the mentor accepts, with the learners, the
 * mentor, the innovation, the terms the team accepted when applying, and the date. The QR checks the mentor's
 * acceptance certificate code; each member's own code is listed too.
 */
final class AcceptancePdf
{
    public function __construct(private readonly DocumentStorage $storage) {}

    public function issue(MentorshipRequest $r, Mentorship $m, User $by): void
    {
        $m->loadMissing('team.members', 'mentor');
        $latin = fn (string $t): string => (string) (@iconv('UTF-8', 'windows-1252//TRANSLIT', $t) ?: preg_replace('/[^\x20-\x7E\n]/', '?', $t));
        $codes = Achievement::with('user:id,name')->where('type', 'mentorship_accepted')->where('subject_type', $r->getMorphClass())->where('subject_id', $r->id)->get();
        $mentorCode = $codes->firstWhere('user_id', $m->mentor_id)->code ?? $codes->first()->code ?? null;
        $venture = $r->venture_id !== null ? Venture::find($r->venture_id) : Venture::where('team_id', $m->team_id)->first();
        $profile = MentorProfile::where('user_id', $m->mentor_id)->first();
        $terms = $r->offer_terms ?? [];

        $pdf = new FPDF;
        $pdf->SetMargins(18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $pdf->SetTitle($latin('Acceptance certificate: '.$m->team->name));
        if ($mentorCode !== null) {
            MentorshipRecordPdf::qr($pdf, rtrim((string) config('app.url'), '/').'/certificates/'.$mentorCode, 152, 16, 40);
        }
        $pdf->SetTextColor(11, 127, 103);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(0, 5, 'GRASSROOTS ENTERPRISE', 0, 1);
        $pdf->SetTextColor(11, 27, 43);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->Cell(130, 10, 'Acceptance certificate', 0, 1);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->MultiCell(130, 6, $latin($m->mentor->name.' accepted '.$m->team->name.' for mentoring on '.$m->started_at->copy()->setTimezone('Africa/Johannesburg')->format('j F Y').'.'));
        $pdf->SetY(max($pdf->GetY(), 62));

        $section = function (string $title, string $body) use ($pdf, $latin): void {
            $pdf->Ln(2);
            $pdf->SetFillColor(230, 242, 238);
            $pdf->SetFont('Helvetica', 'B', 11);
            $pdf->Cell(0, 7, $latin($title), 0, 1, 'L', true);
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->MultiCell(0, 5, $latin($body));
        };
        $section('Learners', $m->team->name.': '.$m->team->members->map(fn (User $u): string => $u->name)->implode(', ').'.'
            ."\nApplied ".$r->submitted_at->format('j F Y').($r->guardian_required ? ', with guardian approval on '.($r->guardian_approved_at?->format('j F Y') ?? '-') : '').'.');
        $section('Mentor', $m->mentor->name.($profile?->headline ? ', '.$profile->headline : '').'.');
        $section('Innovation', trim(($venture !== null ? $venture->name.($venture->tagline ? ': '.$venture->tagline : '')."\n" : '')
            .($m->team->sector ? 'Sector: '.str_replace('_', ' ', $m->team->sector)."\n" : '')
            .'In the team\'s words: '.Str::limit($r->pitch, 900)));
        $section('Terms the team accepted when applying', trim(($terms['summary'] ?? 'Mentoring with nothing asked in return.')
            .(isset($terms['supportMonths']) && $terms['supportMonths'] ? "\nSupport for ".$terms['supportMonths'].' months.' : '')
            .(! empty($terms['services']) ? "\nHelp with: ".implode(', ', (array) $terms['services']).'.' : '')
            .(! empty($terms['notes']) ? "\nOther conditions: ".$terms['notes'] : '')
            ."\n".Funds::stakeSentence($m)));
        $section('Certificates', $codes->map(fn (Achievement $a): string => $a->user->name.': '.$a->code)->implode("\n")
            ."\nCheck any of them at ".rtrim((string) config('app.url'), '/').'/certificates/{code}.');
        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetTextColor(90, 100, 110);
        $pdf->MultiCell(0, 4, $latin('Applying with these terms and accepting in the Grassroots Enterprise app are recorded with the time and the person who did it. '
            .'Both sides also sign the mentorship agreement on the Record tab of the team workspace.'));

        $path = tempnam(sys_get_temp_dir(), 'accept');
        file_put_contents($path, $pdf->Output('S'));
        $file = new UploadedFile($path, 'acceptance-certificate-'.Str::slug($m->team->name).'.pdf', 'application/pdf', null, true);
        $m->update(['acceptance_document_id' => $this->storage->store($file, $m->team, $by)->id]);
        @unlink($path);
    }
}
