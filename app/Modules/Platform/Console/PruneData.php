<?php

namespace App\Modules\Platform\Console;

use App\Modules\Platform\Ai\AiInteraction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * S10.3 POPIA: keep personal information no longer than needed. The schedule is in
 * docs/compliance/legal-pack.md; records the law or the platform must keep (audit log, consents,
 * signed documents, invoices, safeguarding cases) are not touched here.
 */
class PruneData extends Command
{
    public const SCHEDULE = [
        'outbound_messages' => ['months' => 12, 'what' => 'WhatsApp and SMS delivery log'],
        'inbound_messages' => ['months' => 12, 'what' => 'Messages received on the WhatsApp line'],
        'user_activity_days' => ['months' => 13, 'what' => 'Days each person used the platform (engagement counts)'],
        'ai_discarded' => ['months' => 6, 'what' => 'AI drafts people discarded'],
    ];

    protected $signature = 'data:prune';

    protected $description = 'Delete personal information past its retention period';

    public function handle(): int
    {
        $removed = [
            'outbound_messages' => DB::table('outbound_messages')->where('created_at', '<', now()->subMonths(self::SCHEDULE['outbound_messages']['months']))->delete(),
            'inbound_messages' => DB::table('inbound_messages')->where('created_at', '<', now()->subMonths(self::SCHEDULE['inbound_messages']['months']))->delete(),
            'user_activity_days' => DB::table('user_activity_days')->where('day', '<', now()->subMonths(self::SCHEDULE['user_activity_days']['months'])->toDateString())->delete(),
            'ai_discarded' => AiInteraction::where('status', AiInteraction::DISCARDED)->where('created_at', '<', now()->subMonths(self::SCHEDULE['ai_discarded']['months']))->delete(),
        ];
        foreach ($removed as $what => $count) {
            $this->line("{$what}: {$count} removed");
        }

        return self::SUCCESS;
    }
}
