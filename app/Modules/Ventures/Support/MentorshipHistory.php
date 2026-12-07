<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Facades\DB;

/**
 * Mentorship history attached to a pitch: the team's mentor and their conversations.
 * Scheduled sessions arrive with the workspace (Sprint 4); until then sessions count as 0.
 */
final class MentorshipHistory
{
    /** @return array{mentor: string|null, since: string|null, sessions: int, lastSession: string|null, messages: int, approvedToPitch: bool, approvalNote: string|null} */
    public static function for(Venture $venture): array
    {
        $mentorship = $venture->team_id === null ? null
            : Mentorship::with('mentor:id,name')->where('team_id', $venture->team_id)->where('status', 'active')->latest('id')->first();

        $messages = 0;
        if ($mentorship !== null) {
            $memberIds = DB::table('team_members')->where('team_id', $venture->team_id)->pluck('user_id');
            $conversationIds = DB::table('conversation_participants')->where('user_id', $mentorship->mentor_id)->pluck('conversation_id');
            $messages = DB::table('messages')->whereIn('conversation_id', $conversationIds)->whereIn('user_id', $memberIds->push($mentorship->mentor_id))->whereNull('deleted_at')->count();
        }

        $sessions = $mentorship === null ? collect()
            : Meeting::where('mentorship_id', $mentorship->id)->where('status', 'completed')->orderByDesc('starts_at')->get(['starts_at']);

        $note = $venture->pitch()->whereNotNull('mentor_approved_at')->value('mentor_note');

        return [
            'mentor' => $mentorship?->mentor->name,
            'since' => $mentorship?->started_at->toFormattedDateString(),
            'sessions' => $sessions->count(),
            'lastSession' => $sessions->first()?->starts_at->toFormattedDateString(),
            'messages' => $messages,
            'approvedToPitch' => is_string($note),
            'approvalNote' => is_string($note) ? $note : null,
        ];
    }
}
