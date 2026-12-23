<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\CheckinSurvey;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Identity\Home\Home;
use App\Modules\Identity\Support\NextStep;
use App\Modules\Mentorship\Support\MentorMatches;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('profile');

        return Inertia::render('dashboard', [
            // S21.2 The home for the role the person is viewing as.
            'home' => Home::build($user),
            // S36 The one thing to do first, at the top of every home page.
            'now' => ActionInbox::first($user),
            'nextStep' => NextStep::for($user),
            'profileProgress' => (int) round(count($user->profile->completed_steps ?? []) / 2 * 100),
            // S11.2 A check-in waiting to be answered.
            // QA 23 Dec: students see the mentors who match their idea on their home page, right after sign-up.
            'mentorMatches' => MentorMatches::forHome($user),
            'checkinDay' => CheckinSurvey::where('user_id', $user->id)->pending()->max('day'),
        ]);
    }
}
