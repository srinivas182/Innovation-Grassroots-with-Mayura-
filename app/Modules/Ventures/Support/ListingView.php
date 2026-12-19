<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Ecosystem\Http\Controllers\PilotController;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Support\SupplierReadiness;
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
            'sections' => collect(Pitch::SECTIONS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => Pitch::READER_LABELS[$key] ?? $label, 'text' => $pitch->{$key}])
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
                'thesis' => $approved->thesis, 'date' => $approved->decided_at?->format('j M Y'),
            ],
            'fees' => config('ventures.fees'),
            // S5-D: completed pilot results and the supplier-ready badge.
            'pilots' => Pilot::with('organisation:id,name')->where('venture_id', $venture->id)->where('status', 'completed')->latest('completed_at')->get()
                ->map(fn (Pilot $p): array => PilotController::result($p))->values(),
            'supplierReady' => SupplierReadiness::isReady($venture),
            // S19.1 how it was built: timeline, backers and prototype evidence.
            'passport' => VenturePassport::for($venture),
            // S6-D2: demo-day recordings (links only).
            'recordings' => Event::published()->whereNotNull('recording_url')->whereHas('ventures', fn ($q) => $q->where('ventures.id', $venture->id))
                ->latest('starts_at')->get()->map(fn (Event $e): array => ['title' => $e->title, 'url' => (string) $e->recording_url, 'date' => $e->starts_at->format('j M Y')])->values(),
        ];
    }
}
