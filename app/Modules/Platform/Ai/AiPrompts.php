<?php

namespace App\Modules\Platform\Ai;

use App\Modules\Investing\Http\Controllers\PitchFeedController;
use App\Modules\Mentorship\Http\Controllers\MentorProfileController;
use App\Modules\Mentorship\Http\Controllers\Workspace\WorkspaceController;
use App\Modules\Mentorship\Support\TeamPlanTemplates;
use App\Modules\Ventures\Http\Controllers\Admin\DueDiligenceController;
use App\Modules\Ventures\Http\Controllers\CopilotController;
use App\Modules\Ventures\Http\Controllers\PitchController;

/**
 * S9.2 Every AI instruction the platform uses, with its default text in code. Staff can save
 * a new version in the back office; the newest version is used from then on.
 */
class AiPrompts
{
    /** @return array<string, array{label: string, default: string}> */
    public static function registry(): array
    {
        return [
            'session_summary' => ['label' => 'Mentor: session summary', 'default' => WorkspaceController::SUMMARY_PROMPT],
            'mentor_profile' => ['label' => 'Mentor: draft my profile', 'default' => MentorProfileController::DRAFT_PROMPT],
            'plan_draft' => ['label' => 'Team and mentor: draft the team plan', 'default' => TeamPlanTemplates::PROMPT],
            'goal_suggestion' => ['label' => 'Mentor: next steps for a goal that is behind', 'default' => WorkspaceController::SUGGEST_PROMPT],
            'readiness_gaps' => ['label' => 'Founder: how to raise the readiness score', 'default' => PitchController::GAPS_PROMPT],
            'copilot' => ['label' => 'Founder: AI copilot (shared opening)', 'default' => CopilotController::BASE_PROMPT],
            'review_thesis' => ['label' => 'Staff: due-diligence thesis', 'default' => DueDiligenceController::THESIS_PROMPT],
            'data_room_summary' => ['label' => 'Investor: data-room summary and questions', 'default' => PitchFeedController::SUMMARY_PROMPT],
            'dashboard.mentor' => ['label' => 'Mentor dashboard briefing', 'default' => DashboardCopilot::PROMPTS['mentor']],
            'dashboard.investor' => ['label' => 'Investor dashboard briefing', 'default' => DashboardCopilot::PROMPTS['investor']],
            'dashboard.organisation' => ['label' => 'Organisation dashboard briefing', 'default' => DashboardCopilot::PROMPTS['organisation']],
            'dashboard.staff' => ['label' => 'Staff operations briefing', 'default' => DashboardCopilot::PROMPTS['staff']],
        ];
    }

    public static function current(string $key): ?AiPrompt
    {
        return AiPrompt::where('key', $key)->orderByDesc('version')->first();
    }

    /** The newest saved version, or the default in code. */
    public static function get(string $key): string
    {
        return self::current($key)->body ?? (self::registry()[$key]['default'] ?? '');
    }
}
