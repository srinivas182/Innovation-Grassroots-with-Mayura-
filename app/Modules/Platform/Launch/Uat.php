<?php

namespace App\Modules\Platform\Launch;

use App\Models\User;
use App\Modules\Platform\Launch\Models\UatReport;
use App\Modules\Platform\Launch\Models\UatSignoff;
use App\Modules\Platform\Launch\Models\UatStepResult;

/**
 * S11.1 Test scripts per role, progress and the sign-off rule: a role can be signed off only when
 * every step's latest result is a pass and no blocker or major problem is still open for it.
 */
class Uat
{
    public static function enabled(): bool
    {
        return (bool) config('uat.enabled');
    }

    /** @return array<string, array{label: string, steps: array<string, array{0: string, 1: string}>}> */
    public static function scripts(): array
    {
        return config('uat.scripts', []);
    }

    /**
     * The scripts this person can work through: their own roles, or every script for staff.
     *
     * @return list<string>
     */
    public static function rolesFor(User $user): array
    {
        if ($user->can('staff')) {
            return array_keys(self::scripts());
        }

        return array_values(array_intersect(array_keys(self::scripts()), $user->roleNames()));
    }

    /**
     * Each step's latest result across all testers.
     *
     * @return array<string, string> step key => pass|fail
     */
    public static function latest(string $role): array
    {
        $latest = [];
        foreach (UatStepResult::where('role', $role)->orderBy('updated_at')->orderBy('id')->get() as $result) {
            $latest[$result->step] = $result->result;
        }

        return $latest;
    }

    /**
     * Progress and sign-off state for every role.
     *
     * @return list<array{role: string, label: string, steps: int, passed: int, failed: int, blocking: int, open: int, canSignOff: bool, signoff: array{by: string, at: string, notes: string|null}|null}>
     */
    public static function progress(): array
    {
        $rows = [];
        foreach (self::scripts() as $role => $script) {
            $latest = array_intersect_key(self::latest($role), $script['steps']);
            $passed = count(array_filter($latest, fn (string $r): bool => $r === 'pass'));
            $blocking = UatReport::where('role', $role)->whereIn('severity', UatReport::BLOCKING)->whereIn('status', UatReport::UNRESOLVED)->count();
            $signoff = UatSignoff::where('role', $role)->first();
            $rows[] = [
                'role' => $role, 'label' => $script['label'], 'steps' => count($script['steps']), 'passed' => $passed,
                'failed' => count($latest) - $passed, 'blocking' => $blocking,
                'open' => UatReport::where('role', $role)->whereIn('status', UatReport::UNRESOLVED)->count(),
                'canSignOff' => $passed === count($script['steps']) && $blocking === 0,
                'signoff' => $signoff === null ? null : ['by' => $signoff->signed_by, 'at' => $signoff->signed_at->toFormattedDateString(), 'notes' => $signoff->notes],
            ];
        }

        return $rows;
    }

    public static function canSignOff(string $role): bool
    {
        foreach (self::progress() as $row) {
            if ($row['role'] === $role) {
                return $row['canSignOff'];
            }
        }

        return false;
    }

    /** Every role signed off: the S11.1 "done when". */
    public static function complete(): bool
    {
        return UatSignoff::whereIn('role', array_keys(self::scripts()))->count() === count(self::scripts());
    }
}
