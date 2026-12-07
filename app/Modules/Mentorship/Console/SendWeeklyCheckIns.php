<?php

namespace App\Modules\Mentorship\Console;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Messaging\Models\WhatsAppSession;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * S6-A1 Monday check-in on WhatsApp to members of mentored teams. The reply becomes the team's
 * weekly update (handled by the learning bot). Teams that already posted this week are skipped.
 */
class SendWeeklyCheckIns extends Command
{
    protected $signature = 'whatsapp:check-ins';

    protected $description = 'Ask mentored team members for a one-line progress update on WhatsApp';

    public function handle(WhatsAppGateway $whatsApp): int
    {
        $sent = 0;
        $asked = [];
        $mentorships = Mentorship::with('team.members')->where('status', 'active')->whereNull('ended_at')->get();

        foreach ($mentorships as $mentorship) {
            $team = $mentorship->team;
            if (WeeklyUpdate::where('team_id', $team->id)->whereDate('week_of', now()->startOfWeek()->toDateString())->exists()) {
                continue;
            }
            /** @var User $member */
            foreach ($team->members as $member) {
                if ($member->mobile === null || $member->mobile_verified_at === null || isset($asked[$member->id])) {
                    continue;
                }
                $asked[$member->id] = true;
                $receipt = $whatsApp->sendTemplate($member->mobile, 'weekly_check_in', ['name' => Str::before($member->name, ' '), 'team' => $team->name]);
                if ($receipt->status === 'blocked') {
                    continue;
                }
                WhatsAppSession::updateOrCreate(['phone' => $member->mobile], ['user_id' => $member->id, 'state' => 'check_in', 'data' => ['team' => $team->id]]);
                $sent++;
            }
        }
        $this->info("Asked {$sent} people.");

        return self::SUCCESS;
    }
}
