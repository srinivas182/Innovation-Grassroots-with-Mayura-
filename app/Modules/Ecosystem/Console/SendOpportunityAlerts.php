<?php

namespace App\Modules\Ecosystem\Console;

use App\Models\User;
use App\Modules\Ecosystem\Models\FundingProgramme;
use App\Modules\Ecosystem\Models\PilotBrief;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * S6-A1 Daily WhatsApp alerts for new Funding Hub programmes and pilot briefs from the last day,
 * to people who chose WhatsApp for funding alerts and whose sectors and province match.
 */
class SendOpportunityAlerts extends Command
{
    protected $signature = 'opportunities:alerts';

    protected $description = 'Send WhatsApp alerts for new funding programmes and pilot briefs';

    public function handle(WhatsAppGateway $whatsApp): int
    {
        $since = now()->subDay();
        $opportunities = collect();
        foreach (FundingProgramme::where('published', true)->where('created_at', '>=', $since)->get() as $p) {
            $opportunities->push(['title' => $p->name, 'detail' => Str::limit($p->summary, 120), 'link' => url('/funding'),
                'sectors' => $p->sectors ?? [], 'provinces' => $p->provinces ?? []]);
        }
        foreach (PilotBrief::with('organisation')->whereNotNull('published_at')->where('published_at', '>=', $since)->get() as $b) {
            $opportunities->push(['title' => 'Pilot: '.$b->title, 'detail' => $b->organisation->name.' is looking for a venture to run a pilot.',
                'link' => url('/pilots/briefs/'.$b->slug), 'sectors' => array_filter([$b->sector]), 'provinces' => array_filter([$b->province])]);
        }
        if ($opportunities->isEmpty()) {
            return self::SUCCESS;
        }

        $sent = 0;
        User::with('profile')->whereNotNull('mobile_verified_at')->whereNotNull('mobile')->chunkById(200, function ($users) use ($opportunities, $whatsApp, &$sent): void {
            /** @var User $user */
            foreach ($users as $user) {
                if (! in_array('whatsapp', Notifier::channelsFor($user, Category::Funding), true)) {
                    continue;
                }
                $sectors = $user->profile->sectors ?? [];
                $province = $user->profile?->province;
                foreach ($opportunities as $o) {
                    $sectorMatch = $o['sectors'] === [] || $sectors === [] || array_intersect($o['sectors'], $sectors) !== [];
                    $provinceMatch = $o['provinces'] === [] || $province === null || in_array($province, $o['provinces'], true);
                    if ($sectorMatch && $provinceMatch) {
                        $whatsApp->sendTemplate((string) $user->mobile, 'opportunity_alert', ['title' => $o['title'], 'detail' => $o['detail'], 'link' => $o['link']]);
                        $sent++;
                    }
                }
            }
        });
        $this->info("Sent {$sent} alerts.");

        return self::SUCCESS;
    }
}
