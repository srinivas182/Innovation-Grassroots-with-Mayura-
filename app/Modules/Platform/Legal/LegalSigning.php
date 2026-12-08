<?php

namespace App\Modules\Platform\Legal;

use App\Models\User;
use App\Modules\Identity\Actions\VerifyOneTimeCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Legal\Models\LegalSignature;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Documents\StampedPdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Makes deal documents from the current template version and signs them in the app with a
 * WhatsApp or SMS code (S6-C2). When every party has signed, a PDF with the signature record
 * is stored so each party can download it.
 */
class LegalSigning
{
    public function __construct(private readonly VerifyOneTimeCode $verify, private readonly DocumentStorage $storage) {}

    /**
     * @param  array<string, string>  $values  placeholder => value, e.g. ['{{amount}}' => 'R50 000']
     * @param  list<array{user_id: int, role: string}>  $parties
     */
    public function make(string $templateKey, array $values, array $parties, ?Model $subject = null, ?int $ventureId = null, ?string $appendix = null): LegalDocument
    {
        $version = LegalTemplate::currentFor($templateKey);
        $body = strtr($version->body, $values + ['{{date}}' => now()->format('j F Y')]).($appendix === null ? '' : "\n\n".$appendix);
        if (! $version->isReviewed()) {
            $body = '['.LegalDefaults::REVIEW_NOTICE."]\n\n".$body;
        }

        return LegalDocument::create([
            'legal_template_version_id' => $version->id, 'venture_id' => $ventureId,
            'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(),
            'title' => $version->template->title, 'body' => $body, 'body_hash' => hash('sha256', $body), 'parties' => $parties,
        ]);
    }

    /** Verifies the code and records the signature. Returns true when this completed the document. */
    public function sign(LegalDocument $document, User $user, string $code, ?string $ip, ?string $userAgent): bool
    {
        abort_unless($document->isParty($user) && $document->status === 'awaiting_signatures', 403);
        if ($document->hasSigned($user)) {
            return false;
        }
        $pending = OneTimeCode::where('user_id', $user->id)->where('purpose', OneTimeCode::SIGN)->whereNull('consumed_at')->latest('id')->first();
        $this->verify->handle($user, OneTimeCode::SIGN, $code);

        $completed = DB::transaction(function () use ($document, $user, $ip, $userAgent, $pending): bool {
            LegalSignature::create([
                'legal_document_id' => $document->id, 'user_id' => $user->id, 'role' => (string) $document->roleOf($user), 'name' => $user->name,
                'ip_address' => $ip, 'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255), 'code_channel' => $pending?->channel,
                'signed_at' => now(),
            ]);
            $signed = $document->signatures()->count();
            if ($signed < count($document->parties)) {
                return false;
            }
            $document->update(['status' => 'signed', 'completed_at' => now()]);

            return true;
        });
        app(RecordAuditEvent::class)->handle('legal.signed', $document, [], ['role' => $document->roleOf($user), 'hash' => $document->body_hash]);

        if ($completed) {
            $this->storePdf($document->fresh() ?? $document, $user);
        }

        return $completed;
    }

    private function storePdf(LegalDocument $document, User $by): void
    {
        $pdf = new StampedPdf;
        $pdf->SetMargins(20, 20);
        $pdf->AddPage();
        $latin = fn (string $t): string => (string) (@iconv('UTF-8', 'windows-1252//TRANSLIT', $t) ?: preg_replace('/[^\x20-\x7E\n]/', '?', $t));
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->MultiCell(0, 5, $latin($document->body));
        $pdf->Ln(6);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->MultiCell(0, 5, 'Signed in the Grassroots Enterprise app with a one-time code');
        $pdf->SetFont('Helvetica', '', 9);
        foreach ($document->signatures()->orderBy('signed_at')->get() as $s) {
            $pdf->MultiCell(0, 5, $latin(sprintf('%s (%s) - %s SAST - code by %s - IP %s', $s->name, $s->role,
                $s->signed_at->copy()->setTimezone((string) config('app.timezone'))->format('j M Y H:i'), strtoupper((string) $s->code_channel), $s->ip_address ?? '-')));
        }
        $pdf->MultiCell(0, 5, 'Document fingerprint (SHA-256): '.$document->body_hash);

        $path = tempnam(sys_get_temp_dir(), 'legal');
        file_put_contents($path, $pdf->Output('S'));
        $file = new UploadedFile($path, str($document->title)->slug().'-signed.pdf', 'application/pdf', null, true);
        $stored = $this->storage->store($file, $document, $by);
        $document->update(['signed_pdf_id' => $stored->id]);
        @unlink($path);
    }
}
