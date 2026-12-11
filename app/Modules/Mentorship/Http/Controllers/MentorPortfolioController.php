<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\Referrals;
use App\Modules\Ecosystem\Support\Seo;
use App\Modules\Identity\Enums\Province;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorOutcome;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ST-07/S5-B2 Public mentor portfolio. Verified results come from the platform's own records;
 * results the mentor reports themselves are shown separately and labelled.
 */
class MentorPortfolioController extends Controller
{
    public function __invoke(Request $request, MentorProfile $mentor): Response
    {
        abort_unless(MentorVetting::listed()->whereKey($mentor->id)->exists(), 404);
        $mentorships = Mentorship::where('mentor_id', $mentor->user_id);
        $teamIds = (clone $mentorships)->pluck('team_id');
        $viewer = $request->user();

        return Inertia::render('mentorship/portfolio', [
            'mentor' => [
                'id' => $mentor->id, 'userId' => $mentor->user_id, 'name' => $mentor->user->name, 'headline' => $mentor->headline, 'bio' => $mentor->bio,
                'sectors' => $mentor->sectors ?? [], 'stages' => $mentor->stages ?? [], 'languages' => $mentor->languages ?? [], 'expertise' => $mentor->expertise ?? [],
                'province' => $mentor->province !== null ? Province::tryFrom($mentor->province)?->label() : null,
                'capacity' => $mentor->capacity, 'accepting' => MentorCapacity::hasRoom($mentor), 'days' => array_keys($mentor->availability ?? []),
                'alumni' => Referrals::isAlumni($mentor->user),
                // S19.3 the mentor's home support organisation, if any.
                'homeOrganisation' => $mentor->home_organisation_id !== null ? Organisation::whereKey($mentor->home_organisation_id)->value('name') : null,
            ],
            'outcomes' => [
                'teamsMentored' => $teamIds->unique()->count(),
                'activeTeams' => (clone $mentorships)->where('status', 'active')->count(),
                'sessions' => Meeting::whereIn('mentorship_id', (clone $mentorships)->pluck('id'))->where('status', 'completed')->count(),
                'pitchesApproved' => Pitch::where('mentor_approved_by', $mentor->user_id)->count(),
                'venturesListed' => Venture::whereIn('team_id', $teamIds)->where('status', VentureStatus::Live)->count(),
                'challengeWins' => DB::table('challenge_submissions')->whereIn('team_id', $teamIds)->where('status', 'winner')->count(),
                // S6-C2: verified round closes of ventures from the mentor's teams.
                'funded' => FundingRound::verified()->whereIn('venture_id', Venture::whereIn('team_id', $teamIds)->select('id'))->distinct()->count('venture_id'),
                'investmentRaised' => (int) FundingRound::verified()->whereIn('venture_id', Venture::whereIn('team_id', $teamIds)->select('id'))->sum('total_raised'),
            ],
            'reported' => MentorOutcome::where('mentor_id', $mentor->user_id)->orderByDesc('year')->latest('id')->get()
                ->map(fn (MentorOutcome $o): array => $o->only(['id', 'title', 'description', 'year', 'link'])),
            // S19.2 what they put in and ask in return, with the platform-calculated track record.
            'offer' => MentorOffers::card($mentor->user_id),
            'isOwn' => $viewer !== null && $viewer->getKey() === $mentor->user_id,
            'signedIn' => $viewer !== null,
        ])->withViewData(['meta' => Seo::page($mentor->user->name.', mentor', $mentor->headline ?? 'Vetted mentor on Grassroots Enterprise', [[
            '@context' => 'https://schema.org', '@type' => 'Person', 'name' => $mentor->user->name, 'description' => $mentor->headline,
            'knowsAbout' => array_merge($mentor->sectors ?? [], $mentor->expertise ?? []), 'url' => url('/mentors/'.$mentor->id),
        ]])]);
    }

    public function storeOutcome(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole('mentor'), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:1000'],
            'year' => ['nullable', 'integer', 'min:1980', 'max:'.now()->year], 'link' => ['nullable', 'url:https', 'max:300'],
        ]);
        MentorOutcome::create($data + ['mentor_id' => $user->id]);

        return back();
    }

    public function destroyOutcome(Request $request, MentorOutcome $outcome): RedirectResponse
    {
        abort_unless($outcome->mentor_id === $request->user()?->getKey(), 403);
        $outcome->delete();

        return back();
    }
}
