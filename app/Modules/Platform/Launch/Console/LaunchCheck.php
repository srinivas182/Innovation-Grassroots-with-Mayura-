<?php

namespace App\Modules\Platform\Launch\Console;

use App\Modules\Platform\Launch\LaunchStages;
use Illuminate\Console\Command;

/**
 * S11.3 Every go-live check in one place; S18.2 per launch stage. Run on production before switching DNS and after each
 * deploy; it fails while anything is open. Items only people can confirm are in
 * docs/launch/checklist.md.
 */
class LaunchCheck extends Command
{
    protected $signature = 'launch:check {--stage=open : open (day one) or investing (switching commitments on)}';

    protected $description = 'Run every go-live check and list what is still open';

    public function handle(): int
    {
        $stage = (string) $this->option('stage');
        if (! array_key_exists($stage, LaunchStages::STAGES)) {
            $this->error('Use --stage=open or --stage=investing.');

            return self::INVALID;
        }
        $this->line('Stage: '.LaunchStages::STAGES[$stage]);
        $checks = LaunchStages::checks($stage);

        $open = 0;
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? '<info>DONE</info> ' : '<error>OPEN</error> ').$label);
            $open += $ok ? 0 : 1;
        }
        $this->newLine();
        $this->line('Also confirm by hand (docs/launch/checklist.md): DNS and TLS, the payment gateways live, the Information Officer registered, the external penetration test booked within 30 days.');
        $this->line($open === 0 ? '<info>Ready for this stage.</info>' : "<error>{$open} items still open.</error>");

        return $open === 0 ? self::SUCCESS : self::FAILURE;
    }
}
