<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Province;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Ventures\Models\Pitch;
use Inertia\Inertia;
use Inertia\Response;

/** ST-07 Mentor portfolio: verified outcomes only, zero until reported. */
class MentorPortfolioController extends Controller
{
    public function __invoke(MentorProfile $mentor): Response
    {
        abort_unless(MentorVetting::listed()->whereKey($mentor->id)->exists(), 404);
        $mentorships = Mentorship::where('mentor_id', $mentor->user_id);
        $teamIds = (clone $mentorships)->pluck('team_id');

        return Inertia::render('mentorship/portfolio', [
            'mentor' => [
                'id' => $mentor->id, 'userId' => $mentor->user_id, 'name' => $mentor->user->name, 'headline' => $mentor->headline, 'bio' => $mentor->bio,
                'sectors' => $mentor->sectors ?? [], 'stages' => $mentor->stages ?? [], 'languages' => $mentor->languages ?? [], 'expertise' => $mentor->expertise ?? [],
                'province' => $mentor->province !== null ? Province::tryFrom($mentor->province)?->label() : null,
                'capacity' => $mentor->capacity, 'accepting' => MentorCapacity::hasRoom($mentor), 'days' => array_keys($mentor->availability ?? []),
            ],
            'outcomes' => [
                'teamsMentored' => $teamIds->unique()->count(),
                'activeTeams' => (clone $mentorships)->where('status', 'active')->count(),
                'pitchesReady' => Pitch::where('status', 'ready')->whereHas('venture', fn ($q) => $q->whereIn('team_id', $teamIds))->count(),
                // Funding and investment are counted once raises are reported (Sprint 4 onwards).
                'funded' => 0,
                'investmentRaised' => 0,
            ],
        ]);
    }
}
