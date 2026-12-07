<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Ventures\Enums\VentureKind;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;

/**
 * Readiness score (0–100) attached automatically to every pitch. It measures what
 * the platform can check: pitch completeness, company checks and documents.
 * Mentor approval (S3) is a separate gate, not part of this number.
 */
final class ReadinessScore
{
    /** @return array{score: int, parts: list<array{label: string, points: int, max: int}>} */
    public static function for(Venture $venture, ?Pitch $pitch): array
    {
        $registered = $venture->kind === VentureKind::MarketReady;
        $shares = (float) $venture->people()->sum('shareholding');
        $checklist = DataRoomChecklist::progress($venture);

        $parts = [
            ['label' => 'Company basics', 'max' => 10, 'points' => (filled($venture->description) ? 4 : 0) + (filled($venture->sector) ? 3 : 0) + (filled($venture->province) ? 3 : 0)],
            ['label' => $registered ? 'Registered with CIPC' : 'Team linked', 'max' => 10, 'points' => ($registered ? $venture->cipc_number !== null : $venture->team_id !== null) ? 10 : 0],
            ['label' => 'Ownership adds up to 100%', 'max' => 10, 'points' => abs($shares - 100) < 0.01 ? 10 : 0],
            ['label' => 'Pitch sections', 'max' => 25, 'points' => $pitch === null ? 0 : (int) round($pitch->completedSections() / count(Pitch::SECTIONS) * 25)],
            ['label' => 'Deal terms and use of funds', 'max' => 15, 'points' => $pitch?->hasDeal() ? 15 : 0],
            ['label' => 'Pitch deck uploaded', 'max' => 10, 'points' => $pitch?->deck_document_id !== null ? 10 : 0],
            ['label' => 'Data room checklist', 'max' => 20, 'points' => $checklist['total'] === 0 ? 0 : (int) round($checklist['done'] / $checklist['total'] * 20)],
        ];

        return ['score' => array_sum(array_column($parts, 'points')), 'parts' => $parts];
    }
}
