<?php

namespace App\Modules\Mentorship\Console;

use App\Models\User;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Mentorship\Http\Controllers\AdvisorController;
use App\Modules\Mentorship\Models\AdvisorAgreement;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Console\Command;

/**
 * S19.2 When a venture goes to market (listed live, or a pilot completed), a mentor whose accepted
 * offer asked for shares gets an advisor agreement for both sides to sign, on the terms the team
 * accepted. Nothing is issued without both signatures.
 */
class ConvertMentorOffers extends Command
{
    protected $signature = 'mentor-offers:convert';

    protected $description = 'Propose advisor agreements for accepted mentor offers whose ventures went to market';

    public function handle(LegalSigning $legal): int
    {
        $made = 0;
        $requests = MentorshipRequest::with('mentor')->where('status', 'accepted')->whereNotNull('offer_terms')->get()
            ->filter(fn (MentorshipRequest $r): bool => ($r->offer_terms['ask'] ?? null) === 'equity');
        foreach ($requests as $request) {
            if (! Mentorship::where('mentorship_request_id', $request->id)->exists()) {
                continue;
            }
            $ventures = Venture::where('team_id', $request->team_id)->where(fn ($q) => $q->where('status', VentureStatus::Live)
                ->orWhereIn('id', Pilot::where('status', 'completed')->select('venture_id')))->get();
            foreach ($ventures as $venture) {
                if (AdvisorAgreement::where('venture_id', $venture->id)->where('mentor_id', $request->mentor_id)->exists()) {
                    continue;
                }
                /** @var User $mentor */
                $mentor = $request->mentor;
                $terms = $request->offer_terms;
                AdvisorController::createAgreement($mentor, $venture, [
                    'equity_percent' => (float) $terms['equityPercent'], 'hours_per_month' => min(40, (int) $terms['hoursPerMonth']),
                    'term_months' => (int) $terms['vestingMonths'],
                ], $legal, $venture->name.' went to market. These are the terms your team accepted when it applied to '.$mentor->name.'. Read and sign.');
                $made++;
            }
        }
        $this->info("Proposed {$made} advisor agreements.");

        return self::SUCCESS;
    }
}
