<?php

namespace App\Modules\Platform\Legal\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Legal\Models\LegalSignature;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A deal document: read it, sign it with a code, download the signed PDF (S6-C2). */
class LegalDocumentController extends Controller
{
    public function show(Request $request, LegalDocument $document, DocumentStorage $storage): Response
    {
        $user = $this->user($request);
        abort_unless(self::canView($user, $document), 403);
        $pending = OneTimeCode::where('user_id', $user->id)->where('purpose', OneTimeCode::SIGN)->whereNull('consumed_at')->where('expires_at', '>', now())->latest('id')->first();

        return Inertia::render('legal/document', [
            'document' => [
                'id' => $document->id, 'title' => $document->title, 'body' => $document->body, 'status' => $document->status,
                'version' => $document->version->version, 'reviewed' => $document->version->isReviewed(), 'fingerprint' => substr($document->body_hash, 0, 16),
                'pdf' => $document->signedPdf === null ? null : $storage->temporaryLink($document->signedPdf),
            ],
            'signatures' => $document->signatures()->orderBy('signed_at')->get()->map(fn (LegalSignature $s): array => [
                'name' => $s->name, 'role' => $s->role, 'at' => $s->signed_at->setTimezone((string) config('app.timezone'))->format('j M Y H:i'),
            ]),
            'parties' => collect($document->parties)->map(fn (array $p): array => ['role' => $p['role'], 'signed' => $document->signatures()->where('user_id', $p['user_id'])->exists()]),
            'canSign' => $document->status === 'awaiting_signatures' && $document->isParty($user) && ! $document->hasSigned($user),
            'mobile' => $user->mobile === null ? null : MobileNumber::mask($user->mobile),
            'codeSent' => $pending === null ? null : ['channel' => $pending->channel, 'at' => $pending->created_at->format('H:i')],
        ]);
    }

    public function sign(Request $request, LegalDocument $document, LegalSigning $legal): RedirectResponse
    {
        $user = $this->user($request);
        $request->validate(['agree' => ['accepted'], 'code' => ['required', 'digits:6']]);
        $completed = $legal->sign($document, $user, (string) $request->input('code'), $request->ip(), $request->userAgent());
        LegalDocumentSigned::dispatch($document->fresh() ?? $document, $user, $completed);

        return back()->with('status', $completed ? 'document-complete' : 'document-signed');
    }

    public static function canView(User $user, LegalDocument $document): bool
    {
        if ($document->isParty($user) || $user->can('staff')) {
            return true;
        }
        $venture = $document->venture_id === null ? null : Venture::find($document->venture_id);

        return $venture !== null && $venture->isFounder($user);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
