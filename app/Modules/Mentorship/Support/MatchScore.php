<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Assistance;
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
        // S25 Part C The help the team asked for at sign-up against the help the mentor offers: 10 points each, up to 20.
        $wanted = Profile::where('user_id', $team->created_by)->value('assistance');
        $offered = Profile::where('user_id', $mentor->user_id)->value('assistance');
        $help = array_values(array_intersect(self::list($wanted), self::list($offered)));
        if ($help !== []) {
            $score += min(20, 10 * count($help));
            $reasons[] = 'Can help with '.implode(' and ', array_map(fn (string $h): string => lcfirst(Assistance::OPTIONS[$h] ?? $h), array_slice($help, 0, 2)));
        }

        return ['score' => min(100, $score), 'reasons' => $reasons];
    }

    /** @return list<string> */
    private static function list(mixed $json): array
    {
        $value = is_string($json) ? json_decode($json, true) : $json;

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
