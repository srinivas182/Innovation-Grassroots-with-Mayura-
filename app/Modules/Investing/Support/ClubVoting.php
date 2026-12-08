<?php

namespace App\Modules\Investing\Support;

use App\Modules\Investing\Models\ClubProposal;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;

/**
 * S9-C1 Decision 3: a proposal passes with a simple majority of the votes cast (for against
 * against), provided at least half the members voted (abstaining counts as voting).
 */
class ClubVoting
{
    /** @return array{members: int, yes: int, no: int, abstain: int, voted: int, quorum: int, quorate: bool, passing: bool} */
    public static function tally(ClubProposal $proposal): array
    {
        $members = $proposal->club->members()->count();
        $votes = $proposal->votes()->pluck('vote');
        $yes = $votes->filter(fn ($v) => $v === 'yes')->count();
        $no = $votes->filter(fn ($v) => $v === 'no')->count();
        $abstain = $votes->filter(fn ($v) => $v === 'abstain')->count();
        $voted = $yes + $no + $abstain;
        $quorum = (int) ceil($members / 2);

        return ['members' => $members, 'yes' => $yes, 'no' => $no, 'abstain' => $abstain, 'voted' => $voted, 'quorum' => $quorum,
            'quorate' => $voted >= $quorum, 'passing' => $voted >= $quorum && $yes > $no];
    }

    /** Closes the vote when the time is up, or as soon as every member has voted. */
    public static function closeIfDue(ClubProposal $proposal): bool
    {
        if ($proposal->status !== 'open') {
            return false;
        }
        $tally = self::tally($proposal);
        if ($proposal->closes_at->isFuture() && $tally['voted'] < $tally['members']) {
            return false;
        }
        $passed = $tally['passing'];
        $note = ! $tally['quorate'] ? "Not enough members voted ({$tally['voted']} of {$tally['members']}; {$tally['quorum']} needed)."
            : "{$tally['yes']} for, {$tally['no']} against, {$tally['abstain']} abstained.";
        $proposal->update(['status' => $passed ? 'passed' : 'failed', 'decided_at' => now(), 'outcome_note' => $note]);
        $venture = $proposal->venture;
        foreach ($proposal->club->members as $member) {
            app(Notifier::class)->send($member, Category::Funding, $proposal->club->name.': '.$venture->name.' '.($passed ? 'passed' : 'did not pass'),
                $note.($passed ? (Syndicates::available()
                    ? ' The proposer can turn it into a syndicate; you will be invited to back it with your pledge. Nobody is committed automatically.'
                    : ' Each member who wants to take part commits in their own name from the venture\'s investor workspace.') : ''),
                '/investor/clubs/'.$proposal->club->slug, 'Open the club');
        }

        return true;
    }
}
