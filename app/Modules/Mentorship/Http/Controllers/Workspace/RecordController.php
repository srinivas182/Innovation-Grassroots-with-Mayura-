<?php

namespace App\Modules\Mentorship\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRecord;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\JourneyCertificates;
use App\Modules\Mentorship\Support\MentorshipEvidence;
use App\Modules\Mentorship\Support\MentorshipRecordPdf;
use App\Modules\Mentorship\Support\ProjectPack;
use App\Modules\Mentorship\Support\TeamPlanBoard;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\PrototypeEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S42–S43 The workspace's Record tab: every item of evidence with both sides' signatures, click-to-sign for the
 * agreement and monthly hours, and the Mentorship Record PDF with a QR check.
 */
class RecordController extends Controller
{
    public function index(Request $request, Team $team): Response
    {
        $user = $this->viewer($request, $team);
        $m = Workspace::mentorship($team);
        abort_if($m === null, 404);
        $items = MentorshipEvidence::items($m);

        return Inertia::render('workspace/record', Workspace::frame($team, $user) + [
            'side' => MentorshipEvidence::side($user, $m),
            'groups' => MentorshipEvidence::GROUPS,
            'items' => array_map(fn (array $i): array => $i + ['complete' => MentorshipEvidence::complete($i)], $items),
            'summary' => MentorshipEvidence::summary($m),
            // S47 Certificates of the journey, and the acceptance certificate made when the mentor accepted.
            'certificates' => JourneyCertificates::forMentorship($m, $user),
            'acceptance' => $m->acceptance_document_id !== null ? '/teams/'.$team->slug.'/workspace/record/acceptance' : null,
            'records' => MentorshipRecord::where('mentorship_id', $m->id)->latest('id')->limit(5)->get()->map(fn (MentorshipRecord $r): array => [
                'code' => $r->code, 'issuedAt' => $r->issued_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'),
                'signed' => $r->summary['signed'], 'items' => $r->summary['items'], 'checkUrl' => '/records/'.$r->code,
            ]),
        ]);
    }

    public function sign(Request $request, Team $team): RedirectResponse
    {
        $user = $this->participant($request, $team);
        $m = Workspace::mentorship($team);
        abort_if($m === null, 404);
        $data = $request->validate(['item' => ['required', 'string', 'max:40'], 'confirm' => ['accepted']], ['confirm.accepted' => 'Tick that you have read it and it is correct.']);
        MentorshipEvidence::sign($m, $data['item'], $user, $request->ip(), $request->userAgent());
        $other = MentorshipEvidence::side($user, $m) === 'mentor' ? $team->members()->get() : collect([$m->mentor]);
        foreach ($other as $person) {
            app(Notifier::class)->send($person, Category::Mentoring, $user->name.' signed part of your mentorship record', 'Open the Record tab to read and sign it too.',
                '/teams/'.$team->slug.'/workspace/record', 'Open');
        }

        return back()->with('status', 'Signed and recorded. The other side is asked to sign too.');
    }

    /**
     * S58 Issues 30 Dec: a team member records the working prototype in the workspace (no venture needed). The mentor is
     * told, and "Prototype complete" opens for both sides to sign. Self-reported until HQ checks it.
     */
    public function prototype(Request $request, Team $team): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($team->isMember($user), 403);
        $m = Workspace::mentorship($team);
        abort_if($m === null, 404);
        $data = $request->validate([
            'level' => ['required', 'integer', 'between:3,5'],
            'users_tested' => ['required', 'integer', 'min:0', 'max:10000000'],
            'summary' => ['required', 'string', 'min:20', 'max:1000'],
            'media_url' => ['nullable', 'url:https', 'max:500'],
        ], [
            'level.between' => 'Choose how far the prototype has come.',
            'summary.min' => 'Say in a sentence or two what you built and what you learnt (at least 20 characters).',
            'media_url.url' => 'Paste a full link that starts with https://, for example a video or photos of it working.',
        ]);
        PrototypeEvidence::create([...$data, 'team_id' => $team->id, 'created_by' => $user->id]);
        TeamPlanBoard::log($team, $user, 'added the working prototype for sign-off');
        app(Notifier::class)->send($m->mentor, Category::Mentoring, $team->name.' added their working prototype',
            'Read it on the Record tab and sign “Prototype complete” if it is right.', '/teams/'.$team->slug.'/workspace/record#journey', 'Open the Record tab', urgent: true);

        return back()->with('status', 'Prototype added. Now sign “Prototype complete”; your mentor was asked to sign too.');
    }

    public function issue(Request $request, Team $team, MentorshipRecordPdf $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $user = $this->participant($request, $team);
        $m = Workspace::mentorship($team);
        abort_if($m === null, 404);
        $record = $pdf->issue($m, $user);

        // Retest 28 Dec: the button posts from the page, so tell the browser to open the file itself
        // (a plain redirect was followed in the background and nothing appeared to happen).
        return Inertia::location(route('mentorship.workspace.record.download', [$team, $record->code]));
    }

    public function download(Request $request, Team $team, string $code, DocumentStorage $storage): StreamedResponse
    {
        $user = $this->viewer($request, $team);
        $record = MentorshipRecord::with('document', 'mentorship')->where('code', $code)->firstOrFail();
        abort_unless($record->mentorship->team_id === $team->id && $record->document !== null, 404);

        return $storage->download($record->document, $user);
    }

    public function acceptance(Request $request, Team $team, DocumentStorage $storage): StreamedResponse
    {
        $user = $this->viewer($request, $team);
        $m = Workspace::mentorship($team);
        $doc = $m?->acceptance_document_id !== null ? Document::find($m->acceptance_document_id) : null;
        abort_if($doc === null, 404);

        return $storage->download($doc, $user);
    }

    public function agreement(Request $request, Team $team, ProjectPack $pack): \Symfony\Component\HttpFoundation\Response
    {
        $m = $this->viewed($request, $team);

        return $this->pdf($pack->agreement($m), ProjectPack::fileName($m, 'project-agreement', 'pdf'));
    }

    public function plan(Request $request, Team $team, ProjectPack $pack): \Symfony\Component\HttpFoundation\Response
    {
        $m = $this->viewed($request, $team);

        return $this->pdf($pack->plan($m), ProjectPack::fileName($m, 'project-plan', 'pdf'));
    }

    /** Every project document in one ZIP. Only the team, the mentor and staff can open the workspace, so only they get it. */
    public function everything(Request $request, Team $team, ProjectPack $pack): BinaryFileResponse
    {
        $m = $this->viewed($request, $team);

        return response()->download($pack->zip($m), ProjectPack::fileName($m, 'project-documents', 'zip'), [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend();
    }

    /** Public: anyone with the code (from the QR) can check a record is genuine. Only names, dates and counts. */
    public function check(string $code): Response
    {
        $record = MentorshipRecord::where('code', strtoupper($code))->first();

        return Inertia::render('records/check', ['code' => strtoupper($code), 'record' => $record === null ? null : $record->summary + [
            'issuedAt' => $record->issued_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'), 'fingerprint' => $record->content_hash,
            'active' => $record->mentorship->status === 'active',
        ]]);
    }

    private function viewed(Request $request, Team $team): Mentorship
    {
        $this->viewer($request, $team);
        $m = Workspace::mentorship($team);
        abort_if($m === null, 404);

        return $m->loadMissing('team', 'mentor');
    }

    private function pdf(string $body, string $name): \Illuminate\Http\Response
    {
        return response($body, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function viewer(Request $request, Team $team): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Workspace::canView($user, $team), 403);

        return $user;
    }

    private function participant(Request $request, Team $team): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Workspace::canTakePart($user, $team), 403);

        return $user;
    }
}
