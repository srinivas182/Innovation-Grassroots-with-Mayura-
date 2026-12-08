<?php

namespace App\Modules\Investing\Console;

use App\Modules\Investing\Models\ClubProposal;
use App\Modules\Investing\Support\ClubVoting;
use Illuminate\Console\Command;

/** S9-C1 Closes club votes whose time is up. */
class CloseClubVotes extends Command
{
    protected $signature = 'clubs:close-votes';

    protected $description = 'Close investment club votes that have reached their closing time';

    public function handle(): int
    {
        $closed = 0;
        foreach (ClubProposal::with('club')->where('status', 'open')->where('closes_at', '<=', now())->get() as $proposal) {
            $closed += ClubVoting::closeIfDue($proposal) ? 1 : 0;
        }
        $this->info("{$closed} votes closed.");

        return self::SUCCESS;
    }
}
