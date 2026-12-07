<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Team;

/** How well a mentor fits a team (0–100), with the reasons shown to the team. */
final class MatchScore
{
    /** @return array{score: int, reasons: list<string>} */
    public static function for(Team $team, MentorProfile $mentor): array
    {
        $score = 0;
        $reasons = [];

        if ($team->sector !== null && in_array($team->sector, $mentor->sectors ?? [], true)) {
            $score += 35;
            $reasons[] = 'Knows your sector';
        }
        if ($team->province !== null && $team->province === $mentor->province) {
            $score += 20;
            $reasons[] = 'Same province';
        }
        $shared = array_values(array_intersect($team->languages ?? [], $mentor->languages ?? []));
        if ($shared !== []) {
            $score += 25;
            $reasons[] = 'Speaks '.implode(', ', array_slice($shared, 0, 2));
        }
        if ($team->stage !== null && in_array($team->stage, $mentor->stages ?? [], true)) {
            $score += 20;
            $reasons[] = 'Works with '.$team->stage.'-stage teams';
        }

        return ['score' => $score, 'reasons' => $reasons];
    }
}
