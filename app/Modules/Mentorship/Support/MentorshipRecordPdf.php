<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRecord;
use App\Modules\Ventures\Documents\DocumentStorage;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use FPDF;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * S43 The Mentorship Record: one PDF with every item of the evidence, who signed it and when, and a QR code that opens
 * a public page to check it. Each issue gets a new code; earlier records stay checkable.
 */
final class MentorshipRecordPdf
{
    public function __construct(private readonly DocumentStorage $storage) {}

    public function issue(Mentorship $m, User $by): MentorshipRecord
    {
        $items = MentorshipEvidence::items($m);
        $summary = MentorshipEvidence::summary($m);
        $content = json_encode([$summary, array_map(fn (array $i): array => [$i['key'], $i['statement'], $i['team'], $i['mentor']], $items)], JSON_THROW_ON_ERROR);
        do {
            $code = strtoupper(Str::random(10));
        } while (MentorshipRecord::where('code', $code)->exists());
        $record = MentorshipRecord::create(['mentorship_id' => $m->id, 'code' => $code, 'content_hash' => hash('sha256', $content), 'summary' => $summary,
            'issued_by' => $by->id, 'issued_at' => now()]);

        $path = tempnam(sys_get_temp_dir(), 'record');
        file_put_contents($path, $this->render($record, $items));
        $file = new UploadedFile($path, 'mentorship-record-'.Str::slug($m->team->name).'-'.$code.'.pdf', 'application/pdf', null, true);
        $record->update(['document_id' => $this->storage->store($file, $m->team, $by)->id]);
        @unlink($path);

        return $record;
    }

    public static function checkUrl(MentorshipRecord $record): string
    {
        return rtrim((string) config('app.url'), '/').'/records/'.$record->code;
    }

    /** @param  list<array<string, mixed>>  $items */
    private function render(MentorshipRecord $record, array $items): string
    {
        $s = $record->summary;
        $latin = fn (string $t): string => (string) (@iconv('UTF-8', 'windows-1252//TRANSLIT', $t) ?: preg_replace('/[^\x20-\x7E\n]/', '?', $t));
        $pdf = new FPDF;
        $pdf->SetMargins(18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $pdf->SetTitle($latin('Mentorship Record: '.$s['team']));

        // Cover: who, since when, totals, and the QR code to check it.
        self::qr($pdf, self::checkUrl($record), 152, 16, 40);
        $pdf->SetTextColor(11, 127, 103);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(0, 5, 'GRASSROOTS ENTERPRISE', 0, 1);
        $pdf->SetTextColor(11, 27, 43);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->Cell(130, 10, 'Mentorship Record', 0, 1);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->MultiCell(130, 6, $latin($s['team'].' with '.$s['mentor'].', since '.$s['since']));
        $pdf->Ln(2);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->MultiCell(130, 5, $latin(sprintf('%d sessions (%s hours) - %d milestones done - %d of %d items signed by both sides',
            $s['sessions'], $s['hours'], $s['milestones'], $s['signed'], $s['items'])));
        $pdf->MultiCell(130, 5, $latin('Issued '.$record->issued_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i').' SAST. Record code '.$record->code.'.'));
        $pdf->MultiCell(130, 5, $latin('Check it: scan the code or open '.self::checkUrl($record)));
        $pdf->SetY(max($pdf->GetY(), 62));
        $pdf->Ln(4);

        foreach (MentorshipEvidence::GROUPS as $group => $label) {
            $in = array_values(array_filter($items, fn (array $i): bool => $i['group'] === $group));
            if ($in === []) {
                continue;
            }
            $pdf->SetFillColor(230, 242, 238);
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->Cell(0, 8, $latin($label), 0, 1, 'L', true);
            $pdf->Ln(1);
            foreach ($in as $i) {
                $pdf->SetFont('Helvetica', 'B', 10);
                $pdf->MultiCell(0, 5, $latin((string) $i['title']));
                $pdf->SetFont('Helvetica', '', 9);
                $pdf->MultiCell(0, 4.5, $latin((string) $i['statement']));
                $pdf->SetFont('Helvetica', 'I', 8);
                foreach (['team' => 'Team', 'mentor' => 'Mentor'] as $side => $who) {
                    $sig = $i[$side];
                    if ($sig === null && str_starts_with((string) $i['key'], 'investment:') && $side === 'team') {
                        continue;
                    }
                    $pdf->MultiCell(0, 4.5, $latin($who.': '.($sig === null ? 'not signed' : $sig['name'].', '.$sig['at'].($sig['current'] ? '' : ' (before a change)'))));
                }
                if ($i['note']) {
                    $pdf->MultiCell(0, 4.5, $latin((string) $i['note']));
                }
                $pdf->Ln(2);
            }
        }
        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetTextColor(90, 100, 110);
        $pdf->MultiCell(0, 4, $latin('Fingerprint of this record (SHA-256): '.$record->content_hash.'. Signed in the Grassroots Enterprise app: each click-to-sign keeps the words signed, the time, and the fingerprint of those words. Grassroots Enterprise never holds money.'));

        return $pdf->Output('S');
    }

    /** Draws the QR code as squares, so the PDF needs no image library. */
    public static function qr(FPDF $pdf, string $text, float $x, float $y, float $size): void
    {
        $matrix = (new QRCode(new QROptions(['addQuietzone' => false])))->addByteSegment($text)->getQRMatrix();
        $n = $matrix->getSize();
        $cell = $size / $n;
        $pdf->SetFillColor(11, 27, 43);
        for ($row = 0; $row < $n; $row++) {
            for ($col = 0; $col < $n; $col++) {
                if ($matrix->check($col, $row)) {
                    $pdf->Rect($x + $col * $cell, $y + $row * $cell, $cell, $cell, 'F');
                }
            }
        }
    }
}
