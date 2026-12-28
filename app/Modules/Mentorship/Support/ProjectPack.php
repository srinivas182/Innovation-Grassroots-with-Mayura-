<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Mentorship\Http\Controllers\Workspace\WorkspaceController;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRecord;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\PlanTask;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use FPDF;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * S53 Minutes 28 Dec: the Project Agreement and the Project Plan as their own PDFs, and one ZIP with every
 * project document and piece of evidence. Bank details are never written into any of them.
 */
final class ProjectPack
{
    private const TZ = 'Africa/Johannesburg';

    /** The mentorship agreement on its own, with both signatures. */
    public function agreement(Mentorship $m): string
    {
        $items = MentorshipEvidence::items($m);
        $item = collect($items)->firstWhere('key', 'agreement');
        $pdf = $this->start('Project Agreement', $m->team->name.' with '.$m->mentor->name);
        $this->paragraph($pdf, (string) ($item['statement'] ?? MentorshipEvidence::agreement($m)));
        $pdf->Ln(3);
        $this->heading($pdf, 'Signatures');
        $this->signatures($pdf, $item);
        $this->footer($pdf, 'Signed in the Grassroots Enterprise app with click-to-sign: each signature keeps the words signed and the time. '
            .'If the words change after signing, both sides are asked to sign again.');

        return $pdf->Output('S');
    }

    /** The project plan: every milestone with its dates, status, owner and tasks, and who agreed the plan. */
    public function plan(Mentorship $m): string
    {
        $plan = TeamPlan::where('team_id', $m->team_id)->first();
        $milestones = PlanMilestone::with(['tasks.owner:id,name', 'owner:id,name'])->withCount('comments')->where('team_id', $m->team_id)->orderBy('position')->get();
        $pdf = $this->start('Project Plan', $m->team->name.' with '.$m->mentor->name.($plan !== null ? ', version '.$plan->version : ''));

        $done = $milestones->where('status', 'done')->count();
        $this->paragraph($pdf, sprintf('%d milestones, %d done. %d of %d tasks done.', $milestones->count(), $done,
            $milestones->sum(fn (PlanMilestone $p): int => $p->tasks->whereNotNull('done_at')->count()), $milestones->sum(fn (PlanMilestone $p): int => $p->tasks->count())));
        if ($plan !== null) {
            $item = collect(MentorshipEvidence::items($m))->firstWhere('key', 'plan');
            $this->signatures($pdf, $item);
        }
        $pdf->Ln(3);

        if ($milestones->isEmpty()) {
            $this->paragraph($pdf, 'No milestones yet. The team adds them on the Plan tab.');
        }
        foreach ($milestones as $i => $p) {
            $pdf->SetFillColor(230, 242, 238);
            $pdf->SetFont('Helvetica', 'B', 11);
            $pdf->MultiCell(0, 7, $this->latin(($i + 1).'. '.$p->title), 0, 'L', true);
            $pdf->SetFont('Helvetica', '', 9);
            $facts = array_filter([
                'Status: '.(PlanMilestone::STATUSES[$p->status] ?? $p->status),
                $p->starts_on !== null ? 'Starts '.$p->starts_on->format('j M Y') : null,
                $p->due_on !== null ? 'Due '.$p->due_on->format('j M Y') : null,
                $p->owner !== null ? 'Owner: '.$p->owner->name : null,
                'Discussion: '.$p->comments_count.' '.($p->comments_count === 1 ? 'comment' : 'comments'),
            ]);
            $pdf->MultiCell(0, 5, $this->latin(implode(' - ', $facts)));
            if ($p->done_when) {
                $pdf->MultiCell(0, 5, $this->latin('Done when: '.$p->done_when));
            }
            foreach ($p->tasks as $t) {
                /** @var PlanTask $t */
                $pdf->MultiCell(0, 5, $this->latin(($t->done_at !== null ? '[done] ' : '[ ] ').$t->title
                    .($t->owner !== null ? ' - '.$t->owner->name : '').($t->due_on !== null ? ' - due '.$t->due_on->format('j M Y') : '')));
            }
            if ($p->status === 'done' && $p->team_signed_at !== null && $p->mentor_signed_at !== null) {
                $pdf->SetFont('Helvetica', 'I', 8);
                $pdf->MultiCell(0, 4.5, $this->latin('Signed off by both sides: team '.$p->team_signed_at->copy()->setTimezone(self::TZ)->format('j M Y').', mentor '
                    .$p->mentor_signed_at->copy()->setTimezone(self::TZ)->format('j M Y').'.'));
            }
            $pdf->Ln(2);
        }
        $this->footer($pdf, 'Made from the Plan tab on '.now()->setTimezone(self::TZ)->format('j M Y H:i').' SAST. Changing a milestone asks both sides to sign the plan again.');

        return $pdf->Output('S');
    }

    /**
     * Every project document in one ZIP: the agreement, the plan, the session history, the signed records,
     * the acceptance certificate, the team's files, and money invoices and proofs. Returns the ZIP's path (delete it after sending).
     */
    public function zip(Mentorship $m): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pack');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the ZIP.');
        }
        $contents = ['Project documents for '.$m->team->name.' with '.$m->mentor->name, 'Made '.now()->setTimezone(self::TZ)->format('j M Y H:i').' SAST', ''];
        $add = function (string $name, string $body, string $what) use ($zip, &$contents): void {
            $zip->addFromString($name, $body);
            $contents[] = '- '.$name.': '.$what;
        };

        $add('01 Project Agreement.pdf', $this->agreement($m), 'the agreement and both signatures');
        $add('02 Project Plan.pdf', $this->plan($m), 'milestones, tasks, dates and sign-off');
        $add('03 Session history.csv', $this->sessions($m), 'every session: completed, cancelled (who, when, why) or not marked done');

        $team = $m->team;
        $documents = Document::where('documentable_type', $team->getMorphClass())->where('documentable_id', $team->id)->orderBy('id')->get();
        $records = MentorshipRecord::where('mentorship_id', $m->id)->pluck('document_id')->filter()->all();
        $used = [];
        foreach ($documents as $d) {
            $folder = in_array($d->id, $records, true) ? 'Signed records' : ($d->id === $m->acceptance_document_id ? 'Certificates' : 'Files');
            $body = Storage::disk($d->disk)->get($d->path);
            if ($body === null) {
                continue;
            }
            $add($this->unique($folder.'/'.$this->safe($d->original_name), $used), $body, $folder === 'Files' ? 'shared in the workspace' : strtolower($folder));
        }

        // Money: the invoices and proofs of payment only. Bank details stay encrypted in the app and are never exported.
        foreach (MoneyRequest::where('team_id', $m->team_id)->where('mentor_id', $m->mentor_id)->orderBy('id')->get() as $r) {
            foreach (['invoice_path' => 'invoice', 'proof_path' => 'proof of payment'] as $field => $what) {
                $file = $r->{$field};
                if (! is_string($file) || ($body = Storage::disk(DocumentStorage::disk())->get($file)) === null) {
                    continue;
                }
                $add($this->unique('Money/Request '.$r->id.' '.$what.'.'.pathinfo($file, PATHINFO_EXTENSION), $used), $body, $what.' for R'.number_format($r->amount, 0, '.', ' '));
            }
        }

        $certificates = JourneyCertificates::forMentorship($m);
        if ($certificates !== []) {
            $contents[] = '';
            $contents[] = 'Certificates (open the link to see and check each one):';
            foreach ($certificates as $c) {
                $contents[] = '- '.$c['label'].' - '.$c['holder'].' - '.$c['issuedAt'].' - '.rtrim((string) config('app.url'), '/').'/certificates/'.$c['code'];
            }
        }
        $contents[] = '';
        $contents[] = 'Bank details are not included: they stay encrypted in the app. Grassroots Enterprise never holds money.';
        $zip->addFromString('00 Read me.txt', implode("\r\n", $contents)."\r\n");
        $zip->close();

        return $path;
    }

    public static function fileName(Mentorship $m, string $what, string $extension): string
    {
        return Str::slug($m->team->name).'-'.$what.'-'.now()->setTimezone(self::TZ)->format('Y-m-d').'.'.$extension;
    }

    private function sessions(Mentorship $m): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Date (SAST)', 'Minutes', 'Outcome', 'Agenda', 'Cancelled by', 'Cancelled on', 'Reason'], ',', '"', '');
        foreach (Meeting::with('canceller:id,name')->where('mentorship_id', $m->id)->orderBy('starts_at')->get() as $s) {
            $h = WorkspaceController::history($s);
            fputcsv($out, [$s->starts_at->copy()->setTimezone(self::TZ)->format('Y-m-d H:i'), $s->minutes, Meeting::OUTCOMES[$h['outcome']] ?? 'Upcoming',
                $s->agenda, $h['cancelledBy'], $h['cancelledAt'], $h['cancelReason']], ',', '"', '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    private function start(string $title, string $subtitle): FPDF
    {
        $pdf = new FPDF;
        $pdf->SetMargins(18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $pdf->SetTitle($this->latin($title.': '.$subtitle));
        $pdf->SetTextColor(11, 127, 103);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(0, 5, 'GRASSROOTS ENTERPRISE', 0, 1);
        $pdf->SetTextColor(11, 27, 43);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->Cell(0, 10, $this->latin($title), 0, 1);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->MultiCell(0, 6, $this->latin($subtitle));
        $pdf->Ln(4);

        return $pdf;
    }

    private function heading(FPDF $pdf, string $text): void
    {
        $pdf->SetFont('Helvetica', 'B', 12);
        $pdf->Cell(0, 7, $this->latin($text), 0, 1);
    }

    private function paragraph(FPDF $pdf, string $text): void
    {
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->MultiCell(0, 5.5, $this->latin($text));
    }

    /** @param  array<string, mixed>|null  $item */
    private function signatures(FPDF $pdf, ?array $item): void
    {
        $pdf->SetFont('Helvetica', '', 9);
        foreach (['team' => 'Team', 'mentor' => 'Mentor'] as $side => $who) {
            $sig = $item[$side] ?? null;
            $pdf->MultiCell(0, 5, $this->latin($who.': '.(is_array($sig) ? $sig['name'].', '.$sig['at'].' SAST'.($sig['current'] ? '' : ' (signed an earlier version)') : 'not signed yet')));
        }
    }

    private function footer(FPDF $pdf, string $text): void
    {
        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetTextColor(90, 100, 110);
        $pdf->MultiCell(0, 4, $this->latin($text.' Grassroots Enterprise never holds money.'));
    }

    private function latin(string $t): string
    {
        return (string) (@iconv('UTF-8', 'windows-1252//TRANSLIT', $t) ?: preg_replace('/[^\x20-\x7E\n]/', '?', $t));
    }

    private function safe(string $name): string
    {
        $clean = trim((string) preg_replace('/[^\w .()-]+/u', '_', $name), ' ._');

        return $clean !== '' ? Str::limit($clean, 120, '') : 'file';
    }

    /** @param  array<string, true>  $used */
    private function unique(string $name, array &$used): string
    {
        $candidate = $name;
        for ($n = 2; isset($used[$candidate]); $n++) {
            $candidate = preg_replace('/(\.[^.\/]+)?$/', ' ('.$n.')$1', $name, 1);
        }
        $used[$candidate] = true;

        return (string) $candidate;
    }
}
