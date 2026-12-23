<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Mentorship\Models\MentorshipRequest;

/**
 * S37 An application as a conversation: the pitch, the mentor's question, the answer and the decision, in order, for
 * whichever side is reading ("team" or "mentor"). Also the stage it has reached, for the bar across the top.
 */
final class ApplicationThread
{
    public const STAGES = ['Applied', 'Question', 'Answer', 'Decision'];

    /** @return list<array{id: string, side: string, text: string, label?: string, waiting?: bool, at?: string}> */
    public static function entries(MentorshipRequest $r, string $viewer): array
    {
        $mentor = $r->mentor->name ?? 'The mentor';
        $team = $r->team->name ?? 'The team';
        $team_side = $viewer === 'team' ? 'me' : 'them';
        $mentor_side = $viewer === 'mentor' ? 'me' : 'them';
        $out = [['id' => 'pitch', 'side' => $team_side, 'label' => $viewer === 'team' ? 'Your application' : 'Application from '.$team,
            'text' => (string) $r->pitch, 'at' => $r->submitted_at->format('j M, H:i')]];

        if ($r->question !== null) {
            $out[] = ['id' => 'question', 'side' => $mentor_side, 'label' => $viewer === 'team' ? 'Question for you' : 'You asked',
                'text' => $r->question, 'waiting' => $viewer === 'team' && $r->status === 'question'];
        }
        if ($r->answer !== null) {
            $out[] = ['id' => 'answer', 'side' => $team_side, 'label' => $viewer === 'team' ? 'Your answer' : 'Their answer',
                'text' => $r->answer, 'waiting' => $viewer === 'mentor' && $r->status === 'open'];
        }
        $event = match ($r->status) {
            'accepted' => $viewer === 'team' ? $mentor.' accepted. They are your mentor.' : 'You accepted. You are their mentor.',
            'declined' => $viewer === 'team' ? $mentor.' declined'.($r->decline_reason !== null ? ': '.(MentorshipRequest::DECLINE_REASONS[$r->decline_reason] ?? '') : '.') : 'You declined.',
            'waitlisted' => $viewer === 'team' ? $mentor.' put you on the waitlist.' : 'You put them on your waitlist.',
            'withdrawn' => $r->closed_reason !== null ? (MentorshipRequest::CLOSED_REASONS[$r->closed_reason] ?? 'Closed.') : 'The application was withdrawn.',
            'expired', 'lapsed' => 'Closed: no reply in time.',
            default => null,
        };
        if ($r->status === 'declined' && $r->decline_note) {
            $out[] = ['id' => 'decline-note', 'side' => $mentor_side, 'label' => $viewer === 'team' ? 'Note from '.$mentor : 'Your note', 'text' => $r->decline_note];
        }
        if ($event !== null) {
            $out[] = ['id' => 'event', 'side' => 'event', 'text' => $event, 'at' => $r->responded_at?->format('j M, H:i')];
        }

        return $out;
    }

    /** Index into STAGES: applied, question asked, answered (waiting for the mentor), decided. */
    public static function stage(MentorshipRequest $r): int
    {
        return match (true) {
            ! in_array($r->status, MentorshipRequest::OPEN, true) => 3,
            $r->status === 'question' => 1,
            $r->answer !== null => 2,
            default => 0,
        };
    }
}
