<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;

/** The pitch as investors see it. Used for the founder's live listing preview and the reviewer's workspace. */
final class ListingView
{
    /** @return array<string, mixed> */
    public static function for(Venture $venture): array
    {
        $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);
        $approved = $venture->reviews()->where('status', 'approved')->first();

        return [
            'name' => $venture->name, 'tagline' => $venture->tagline, 'description' => $venture->description,
            'sector' => $venture->sector, 'stage' => $venture->stage->value, 'province' => $venture->province, 'website' => $venture->website,
            'registered' => $venture->cipc_number !== null,
            'sections' => collect(Pitch::SECTIONS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'text' => $pitch->{$key}])
                ->filter(fn (array $s): bool => filled($s['text']))->values(),
            'deal' => $pitch->deal_type === null ? null : [
                'type' => $pitch->deal_type->label(), 'amount' => $pitch->amount, 'terms' => $pitch->terms ?? [], 'useOfFunds' => $pitch->use_of_funds ?? [],
            ],
            'videos' => $pitch->videos ?? [],
            'readiness' => ReadinessScore::for($venture, $pitch)['score'],
            'mentorship' => MentorshipHistory::for($venture),
            'dataRoom' => DataRoomChecklist::progress($venture),
            'review' => $approved === null ? null : [
                'grade' => $approved->risk_grade, 'gradeLabel' => VentureReview::GRADES[$approved->risk_grade ?? ''] ?? null,
                'thesis' => $approved->thesis, 'date' => $approved->decided_at?->toFormattedDateString(),
            ],
            'fees' => config('ventures.fees'),
        ];
    }
}
