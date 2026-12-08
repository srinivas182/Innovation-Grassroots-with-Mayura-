<?php

namespace App\Modules\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Console\LapseMentorshipRequests;
use App\Modules\Mentorship\Console\NudgeAtRiskGoals;
use App\Modules\Mentorship\Console\SendSessionReminders;
use App\Modules\Mentorship\Console\SendWeeklyCheckIns;
use App\Modules\Mentorship\Http\Controllers\AdvisorController;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Messaging\MessagingRules;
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

        // A mentor and the members of teams they mentor may message each other (including under-18s).
        MessagingRules::addContactResolver(function (User $user): array {
            $asMentor = Mentorship::where('mentor_id', $user->id)->where('status', 'active')->pluck('team_id');
            $members = DB::table('team_members')->whereIn('team_id', $asMentor)->pluck('user_id');
            $myTeams = DB::table('team_members')->where('user_id', $user->id)->pluck('team_id');
            $mentors = Mentorship::whereIn('team_id', $myTeams)->where('status', 'active')->pluck('mentor_id');

            return $members->merge($mentors)->map(fn ($id): int => (int) $id)->all();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([LapseMentorshipRequests::class, SendSessionReminders::class, NudgeAtRiskGoals::class, SendWeeklyCheckIns::class]);
        }
    }
}
