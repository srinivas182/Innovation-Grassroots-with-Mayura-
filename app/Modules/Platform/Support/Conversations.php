<?php

namespace App\Modules\Platform\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaOfferMessage;
use Illuminate\Support\Carbon;

/**
 * S41d Every back-and-forth reads the same way: a stage bar on top and the conversation as a chat, the viewer's own
 * messages on the right and the other side's on the left, events in the middle, and what waits for the viewer marked.
 * The same shape as a mentor application (ApplicationThread).
 *
 * Each builder returns ['stages' => list<string>, 'current' => int, 'entries' => list<Entry>], where current is the
 * index of the stage in progress (stages.length once finished).
 *
 * @phpstan-type Entry array{id: string, side: string, text: string, label?: string, waiting?: bool, at?: string}
 * @phpstan-type Conversation array{stages: list<string>, current: int, entries: list<Entry>}
 */
final class Conversations
{
    public const QUOTE = ['Asked', 'Quoted', 'Agreed', 'Done'];

    public const QUESTION = ['Asked', 'Answered'];

    public const IDEA_DEAL = ['Offers', 'Agreed', 'Signed', 'Paid'];

    public const MILESTONE = ['Due', 'Evidence', 'Mentor', 'Decision', 'Released'];

    /**
     * @param  'founder'|'provider'  $viewer
     * @return Conversation
     */
    public static function quote(QuoteRequest $q, string $viewer): array
    {
        $founder = $viewer === 'founder' ? 'me' : 'them';
        $provider = $viewer === 'provider' ? 'me' : 'them';
        $out = [self::entry('need', $founder, $q->need, $viewer === 'founder' ? 'You asked for' : ($q->user->name ?? 'The founder').' asks for', $q->created_at)];
        if ($q->amount !== null && $q->quoted_at !== null) {
            $out[] = self::entry('quote', $provider, self::rand($q->amount).($q->valid_until ? ', valid until '.$q->valid_until->format('j M Y') : '').($q->quote_note ? "\n".$q->quote_note : ''),
                $viewer === 'provider' ? 'Your quote' : 'Quote from '.($q->provider->business_name ?? 'the provider'), $q->quoted_at, $viewer === 'founder' && $q->status === 'quoted');
        }
        $event = match ($q->status) {
            'accepted' => ['Quote accepted', $q->accepted_at],
            'declined' => ['Quote declined', null],
            'withdrawn' => ['Request withdrawn', null],
            'completed' => ['Work marked as done', $q->completed_at],
            default => null,
        };
        if ($q->status === 'completed' && $q->accepted_at !== null) {
            $out[] = self::event('accepted', 'Quote accepted', $q->accepted_at);
        }
        if ($event !== null) {
            $out[] = self::event($q->status, $event[0], $event[1]);
        }
        if ($q->review !== null) {
            $out[] = self::entry('review', $founder, str_repeat('★', (int) $q->review->rating).str_repeat('☆', 5 - (int) $q->review->rating).($q->review->body ? "\n".$q->review->body : ''),
                $viewer === 'founder' ? 'Your review' : 'Review', $q->review->created_at);
        }
        if ($viewer === 'provider' && $q->status === 'requested') {
            $out[0]['waiting'] = true;
        }

        return ['stages' => self::QUOTE, 'entries' => $out, 'current' => match ($q->status) {
            'requested' => 1, 'quoted' => 2, 'accepted' => 3, 'completed' => 4, default => $q->amount !== null ? 2 : 1,
        }];
    }

    /**
     * One investor's questions to one venture, oldest first.
     *
     * @param  iterable<InvestorQuestion>  $questions
     * @param  'investor'|'founder'  $viewer
     * @return Conversation
     */
    public static function questions(iterable $questions, string $viewer, ?User $me = null): array
    {
        $out = [];
        $waiting = false;
        foreach ($questions as $q) {
            $mine = $me !== null && $q->user_id === $me->id;
            $askerSide = $viewer === 'investor' ? ($mine ? 'me' : 'them') : 'them';
            $out[] = self::entry('q'.$q->id, $askerSide, $q->body, $viewer === 'founder' ? 'An investor asked' : ($mine ? 'You asked' : 'Another investor asked'),
                $q->created_at, $viewer === 'founder' && $q->answer === null);
            if ($q->answer !== null) {
                $out[] = self::entry('a'.$q->id, $viewer === 'founder' ? 'me' : 'them', $q->answer, $viewer === 'founder' ? 'You answered' : 'The founder answered', $q->answered_at);
            } else {
                $waiting = true;
            }
        }

        return ['stages' => self::QUESTION, 'entries' => $out, 'current' => $out === [] ? 0 : ($waiting ? 1 : 2)];
    }

    /**
     * @param  iterable<IdeaOfferMessage>  $messages
     * @return Conversation
     */
    public static function ideaDeal(IdeaOffer $o, iterable $messages, User $viewer): array
    {
        $out = [];
        foreach ($messages as $m) {
            $verb = match ($m->kind) {
                'offer' => 'made an offer', 'counter' => 'countered', 'accept' => 'accepted', 'decline' => 'declined', 'withdraw' => 'withdrew',
                'message' => 'wrote', 'concluded' => 'signed: deal concluded', default => $m->kind,
            };
            $who = $m->user_id === $viewer->id ? 'You' : $m->user->name;
            $text = trim(($m->amount !== null ? self::rand($m->amount) : '').($m->body ? ($m->amount !== null ? "\n" : '').$m->body : ''));
            if ($text === '') {
                $out[] = self::event('m'.$m->id, $who.' '.$verb, $m->created_at);

                continue;
            }
            $out[] = self::entry('m'.$m->id, $m->user_id === $viewer->id ? 'me' : 'them', $text, $who.' '.$verb, $m->created_at);
        }
        if ($o->status === 'open' && $o->waiting_on === $viewer->id && $out !== []) {
            for ($i = count($out) - 1; $i >= 0; $i--) {
                if ($out[$i]['side'] === 'them') {
                    $out[$i]['waiting'] = true;
                    break;
                }
            }
        }
        if ($o->concluded_at !== null) {
            $out[] = self::event('signed', 'Agreement signed by both', $o->concluded_at);
        }
        if ($o->funds_received_at !== null) {
            $out[] = self::event('paid', 'Money received into escrow', $o->funds_received_at);
        }
        if ($o->released_at !== null) {
            $out[] = self::event('released', 'Paid out and idea transferred', $o->released_at);
        }

        return ['stages' => self::IDEA_DEAL, 'entries' => $out, 'current' => match ($o->status) {
            'open' => 0, 'accepted' => 2, 'concluded' => 3, 'transferred' => 4, default => 0,
        }];
    }

    /**
     * @param  'founder'|'mentor'|'staff'|'investor'  $viewer
     * @return Conversation
     */
    public static function milestone(Milestone $m, string $viewer): array
    {
        $founder = $viewer === 'founder' ? 'me' : 'them';
        $mentor = $viewer === 'mentor' ? 'me' : 'them';
        $staff = $viewer === 'staff' ? 'me' : 'them';
        $out = [self::event('due', 'Evidence needed: '.$m->evidence_required.($m->due_on ? ' · due '.$m->due_on->format('j M Y') : ''), null)];
        if ($m->submitted_at !== null) {
            $out[] = self::entry('evidence', $founder, $m->evidence_text ?: 'Evidence uploaded.', $viewer === 'founder' ? 'Your evidence' : 'Evidence from the founders', $m->submitted_at,
                $viewer === 'mentor' && $m->recommended_at === null && $m->status === 'submitted');
        }
        if ($m->recommended_at !== null) {
            $out[] = self::entry('mentor', $mentor, ($m->mentor_recommends ? 'Recommends approval.' : 'Does not recommend approval yet.').($m->mentor_note ? "\n".$m->mentor_note : ''),
                $viewer === 'mentor' ? 'Your recommendation' : 'The mentor', $m->recommended_at);
        }
        if ($m->decided_at !== null) {
            $out[] = self::entry('decision', $staff, ($m->status === 'rejected' ? 'Not approved.' : 'Approved.').($m->decision_note ? "\n".$m->decision_note : ''),
                $viewer === 'staff' ? 'Your decision' : 'Grassroots team', $m->decided_at, $viewer === 'founder' && $m->status === 'rejected');
        }
        if ($m->appealed_at !== null) {
            $out[] = self::entry('appeal', $founder, (string) $m->appeal_reason, $viewer === 'founder' ? 'Your appeal' : 'The founders appealed', $m->appealed_at);
        }
        if ($m->released_at !== null) {
            $out[] = self::event('released', 'Money released', $m->released_at);
        }

        return ['stages' => self::MILESTONE, 'entries' => $out, 'current' => match ($m->status) {
            'pending', 'rejected' => 1, 'submitted' => 2, 'recommended', 'appealed', 'voting' => 3, 'approved' => 4, 'released' => 5, default => 1,
        }];
    }

    /** @return Entry */
    private static function entry(string $id, string $side, string $text, string $label, ?Carbon $at, bool $waiting = false): array
    {
        return array_filter(['id' => $id, 'side' => $side, 'text' => $text, 'label' => $label, 'waiting' => $waiting ?: null,
            'at' => $at?->copy()->setTimezone('Africa/Johannesburg')->format('j M, H:i')], fn ($v) => $v !== null);
    }

    /** @return Entry */
    private static function event(string $id, string $text, ?Carbon $at): array
    {
        return self::entry($id, 'event', $text, '', $at) + ['label' => ''];
    }

    private static function rand(int $amount): string
    {
        return 'R'.number_format($amount, 0, '.', ' ');
    }
}
