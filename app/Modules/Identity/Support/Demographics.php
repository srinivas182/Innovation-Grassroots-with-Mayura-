<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Models\Demographic;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Support\Carbon;

/**
 * S22.1 Optional demographics with their own POPIA consent. Withdrawing consent deletes the answers; the audit log
 * records that answers changed, never the answers themselves.
 */
class Demographics
{
    public const PURPOSE = 'demographics';

    public const GENDER = [
        'woman' => 'Woman', 'man' => 'Man', 'non_binary' => 'Non-binary', 'another' => 'Another identity', 'prefer_not' => 'Prefer not to say',
    ];

    public const DISABILITY = ['no' => 'No', 'yes' => 'Yes', 'prefer_not' => 'Prefer not to say'];

    public const DISABILITY_TYPES = [
        'sight' => 'Sight', 'hearing' => 'Hearing', 'physical' => 'Physical or mobility', 'learning' => 'Learning or cognitive',
        'psychosocial' => 'Psychosocial', 'other' => 'Other',
    ];

    /** Employment Equity Act groups (decision 1). */
    public const POPULATION_GROUP = [
        'african' => 'African', 'coloured' => 'Coloured', 'indian' => 'Indian', 'white' => 'White', 'other' => 'Other', 'prefer_not' => 'Prefer not to say',
    ];

    public const AGE_BANDS = ['under_18' => 'Under 18', '18_24' => '18–24', '25_35' => '25–35', '36_49' => '36–49', '50_plus' => '50 and over', 'unknown' => 'Not given'];

    public static function consented(User $user): bool
    {
        return Consents::hasAccepted($user, self::PURPOSE);
    }

    /** @param array{gender?: string|null, disability?: string|null, disability_types?: list<string>|null, population_group?: string|null} $answers */
    public static function save(User $user, array $answers): Demographic
    {
        Consents::set($user, self::PURPOSE, true);
        $types = ($answers['disability'] ?? null) === 'yes' ? array_values(array_intersect($answers['disability_types'] ?? [], array_keys(self::DISABILITY_TYPES))) : null;
        $row = Demographic::updateOrCreate(['user_id' => $user->id], [
            'gender' => $answers['gender'] ?? null, 'disability' => $answers['disability'] ?? null,
            'disability_types' => $types ?: null, 'population_group' => $answers['population_group'] ?? null,
        ]);
        app(RecordAuditEvent::class)->handle('demographics.updated', $user);

        return $row;
    }

    public static function withdraw(User $user): void
    {
        Demographic::where('user_id', $user->id)->delete();
        Consents::set($user, self::PURPOSE, false);
        app(RecordAuditEvent::class)->handle('demographics.withdrawn', $user);
    }

    public static function ageBand(?Carbon $dob, ?Carbon $at = null): string
    {
        if ($dob === null) {
            return 'unknown';
        }
        $age = $dob->diffInYears($at ?? now());

        return match (true) {
            $age < 18 => 'under_18', $age <= 24 => '18_24', $age <= 35 => '25_35', $age <= 49 => '36_49', default => '50_plus',
        };
    }
}
