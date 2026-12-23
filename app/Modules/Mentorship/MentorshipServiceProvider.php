<?php

namespace App\Modules\Mentorship;

use App\Models\User;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Mentorship\Console\ConvertMentorOffers;
use App\Modules\Mentorship\Console\LapseMentorshipRequests;
use App\Modules\Mentorship\Console\NudgeAtRiskGoals;
use App\Modules\Mentorship\Console\SendOrganisationMentorAlerts;
use App\Modules\Mentorship\Console\SendSessionReminders;
use App\Modules\Mentorship\Console\SendWeeklyCheckIns;
use App\Modules\Mentorship\Http\Controllers\AdvisorController;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Messaging\MessagingRules;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\VenturePassport;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Mentorship module (Team B): Mentors, vetting, applications, teams, workspace, sessions, goals.
 */
class MentorshipServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Mentorship';
    }

    public function boot(): void
    {
        parent::boot();

        // S7-B2: a signed advisor agreement starts, and advisory shares become a declared conflict.
        Event::listen(LegalDocumentSigned::class, [AdvisorController::class, 'onSigned']);
        // S37 Finishing Mentor onboarding can be the last step before a mentor is listed.
        Event::listen('learning.certificate_issued', function (Certificate $certificate): void {
            if ($certificate->user->hasRole('mentor')) {
                Support\MentorVetting::announceIfListed($certificate->user);
            }
        });

        // S19.2 what mentors put in, on the venture passport, when the team agreed to show it.
        VenturePassport::extend('mentor_investment', function (Venture $venture): array {
            $team = $venture->team;
            if ($team === null || $team->mentor_investment_shared_at === null) {
                return [];
            }
            $entries = MentorInvestment::where('team_id', $team->id);
            $total = (int) (clone $entries)->sum('amount');
            if ($total === 0) {
                return [];
            }
            $verified = (int) (clone $entries)->whereNotNull('verified_at')->sum('amount');
            $zar = fn (int $n): string => 'R'.number_format($n, 0, '.', ' ');

            return ['backers' => [['kind' => 'Mentor investment', 'name' => $zar($total).' put in by mentors',
                'detail' => $verified > 0 ? $zar($verified).' checked against receipts' : 'Self-declared']]];
        });

        // A mentor and the members of teams they mentor may message each other (including under-18s).
        MessagingRules::addContactResolver(function (User $user): array {
            $asMentor = Mentorship::where('mentor_id', $user->id)->where('status', 'active')->pluck('team_id');
            $members = DB::table('team_members')->whereIn('team_id', $asMentor)->pluck('user_id');
            $myTeams = DB::table('team_members')->where('user_id', $user->id)->pluck('team_id');
            $mentors = Mentorship::whereIn('team_id', $myTeams)->where('status', 'active')->pluck('mentor_id');

            return $members->merge($mentors)->map(fn ($id): int => (int) $id)->all();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ConvertMentorOffers::class, Console\ExplainMentorVisibility::class, SendOrganisationMentorAlerts::class, LapseMentorshipRequests::class, SendSessionReminders::class, NudgeAtRiskGoals::class, SendWeeklyCheckIns::class]);
        }
    }
}
