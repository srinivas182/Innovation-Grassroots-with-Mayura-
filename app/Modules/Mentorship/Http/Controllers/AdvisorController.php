<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\AdvisorAgreement;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S7-B2 An optional advisor agreement (ME-16) between a team's mentor and its venture, signed
 * in the app. ★ Advisory shares create a conflict declaration, so that mentor cannot approve
 * the venture's pitch for due diligence.
 */
class AdvisorController extends Controller
{
    public function show(Request $request, Venture $venture): Response
    {
        $user = $this->user($request);
        $mentor = $this->isMentor($user, $venture);
        abort_unless($mentor || $venture->isFounder($user), 403);

        return Inertia::render('mentorship/advisor', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'isMentor' => $mentor,
            'agreements' => AdvisorAgreement::with('mentor:id,name')->where('venture_id', $venture->id)->latest()->get()->map(fn (AdvisorAgreement $a): array => [
                'id' => $a->id, 'mentor' => $a->mentor->name, 'equity' => (float) $a->equity_percent, 'hours' => $a->hours_per_month, 'months' => $a->term_months,
                'status' => $a->status, 'document' => $a->legal_document_id, 'conflict' => $a->hasEquity(),
            ]),
        ]);
    }

    public function propose(Request $request, Venture $venture, LegalSigning $legal): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->isMentor($user, $venture), 403);
        abort_if(AdvisorAgreement::where('venture_id', $venture->id)->where('mentor_id', $user->id)->whereIn('status', ['awaiting_signatures', 'signed'])->exists(), 422,
            'You already have an advisor agreement with this venture.');
        $data = $request->validate([
            'equity_percent' => ['required', 'numeric', 'min:0', 'max:'.MentorOffers::rules()['equity_cap']], 'hours_per_month' => ['required', 'integer', 'between:1,40'],
            'term_months' => ['required', 'integer', 'between:3,60'],
        ], [], ['equity_percent' => 'advisory shares']);
        $agreement = self::createAgreement($user, $venture, $data, $legal);

        return to_route('platform.legal.show', $agreement->legal_document_id);
    }

    /**
     * Creates the agreement and its document for both to sign, and tells the founder. Also used when a
     * mentor's accepted offer turns into shares because the venture went to market (S19.2).
     *
     * @param  array{equity_percent: float|int|string, hours_per_month: int, term_months: int}  $data
     */
    public static function createAgreement(User $user, Venture $venture, array $data, LegalSigning $legal, ?string $reason = null): AdvisorAgreement
    {
        $founder = User::findOrFail($venture->created_by);

        $agreement = DB::transaction(function () use ($user, $venture, $data, $legal, $founder): AdvisorAgreement {
            $agreement = AdvisorAgreement::create(['mentor_id' => $user->id, 'venture_id' => $venture->id] + $data);
            $equity = (float) $data['equity_percent'];
            $appendix = "ADVISOR TERMS\n\n1. The mentor advises the venture for about {$data['hours_per_month']} hours a month for {$data['term_months']} months.\n"
                .($equity > 0
                    ? "2. Advisory shares: {$equity}% of the company's shares, vesting monthly over the term. Because the mentor holds shares, the mentor has a financial interest in the venture and does not approve its pitch or take part in its due diligence on the platform.\n"
                    : "2. No shares or payment. The mentor remains an independent volunteer.\n")
                .'3. Either side may end the advisory role with 30 days\' notice. Unvested shares then lapse.';
            $document = $legal->make('mentorship_agreement', [
                '{{mentor.name}}' => $user->name, '{{venture.name}}' => $venture->name, '{{founders}}' => $founder->name,
            ], [['user_id' => $user->id, 'role' => 'advisor'], ['user_id' => $founder->id, 'role' => 'founder']], $agreement, $venture->id, $appendix);
            $agreement->update(['legal_document_id' => $document->id]);

            return $agreement;
        });
        app(Notifier::class)->send($founder, Category::Mentoring, $user->name.' proposed an advisor agreement', $reason ?? 'Read and sign it.', '/documents/legal/'.$agreement->legal_document_id, 'Open the agreement');

        return $agreement;
    }

    /** When both have signed: the agreement starts, and advisory shares become a declared conflict. */
    public static function onSigned(LegalDocumentSigned $event): void
    {
        if (! $event->completed) {
            return;
        }
        $agreement = AdvisorAgreement::with(['venture', 'mentor'])->where('legal_document_id', $event->document->id)->first();
        if ($agreement === null || $agreement->status !== 'awaiting_signatures') {
            return;
        }
        $declaration = null;
        if ($agreement->hasEquity()) {
            $declaration = ConflictDeclaration::create([
                'user_id' => $agreement->mentor_id, 'subject_type' => 'venture', 'subject_id' => $agreement->venture_id, 'subject_label' => $agreement->venture->name,
                'relationship' => 'financial', 'details' => 'Advisory shares of '.(float) $agreement->equity_percent.'% under the advisor agreement.',
            ]);
        }
        $agreement->update(['status' => 'signed', 'conflict_declaration_id' => $declaration?->id]);
        app(Notifier::class)->send($agreement->mentor, Category::Mentoring, 'Your advisor agreement with '.$agreement->venture->name.' is signed',
            $declaration !== null ? 'Because you hold advisory shares, a conflict of interest is now declared for this venture.' : null, '/documents/legal/'.$event->document->id, 'See the agreement');
    }

    private function isMentor(User $user, Venture $venture): bool
    {
        return $venture->team_id !== null && Mentorship::where('team_id', $venture->team_id)->where('mentor_id', $user->id)->where('status', 'active')->exists();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
