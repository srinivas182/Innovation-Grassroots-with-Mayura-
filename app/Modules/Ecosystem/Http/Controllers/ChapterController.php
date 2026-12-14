<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Support\ChapterStats;
use App\Modules\Ecosystem\Support\Referrals;
use App\Modules\Identity\Enums\Role;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** S7-B1 Campus chapters: ambassadors, referral links, the leaderboard and the participation report. */
class ChapterController extends Controller
{
    /** A referral link: remember it for 30 days and go to sign-up. */
    public function referral(Request $request, string $code): RedirectResponse
    {
        $referral = ReferralCode::where('code', $code)->first();
        $response = redirect('/register');
        // ★ Clicking your own link sets nothing.
        if ($referral !== null && $request->user()?->id === $referral->user_id) {
            return redirect('/referrals');
        }

        return $referral === null ? $response : $response->withCookie(Cookie::make(ReferralCode::COOKIE, $referral->code, 60 * 24 * 30));
    }

    /** Credits a new account to whoever's link was used (S8-D1 adds the fraud checks). */
    public static function credit(User $user, ?string $code, ?string $ip = null): void
    {
        Referrals::credit($user, $code, $ip);
    }

    public function show(Request $request, Organisation $organisation): Response
    {
        $user = $this->user($request);
        abort_unless($organisation->type === OrganisationType::CampusChapter, 404);
        $admin = $organisation->isAdmin($user) || $user->can('staff');
        $ambassador = ReferralCode::where('organisation_id', $organisation->id)->where('user_id', $user->id)->first();
        abort_unless($admin || $ambassador !== null, 403);

        return Inertia::render('organisations/chapter', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name],
            'isAdmin' => $admin,
            'myLink' => $ambassador === null ? null : url('/r/'.$ambassador->code),
            'leaderboard' => ChapterStats::leaderboard($organisation),
            'participation' => $admin ? ChapterStats::participation($organisation) : [],
            'points' => ChapterStats::POINTS,
        ]);
    }

    public function addAmbassador(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($organisation->type === OrganisationType::CampusChapter && ($organisation->isAdmin($user) || $user->can('staff')), 403);
        $data = $request->validate(['email' => ['required', 'email', 'exists:users,email']], ['email.exists' => 'Ask them to join the platform first, then add them.']);
        $person = User::where('email', $data['email'])->firstOrFail();
        $organisation->members()->syncWithoutDetaching([$person->id => ['role' => 'ambassador']]);
        // The role gives the ambassador the Organisation menu item that leads to this chapter.
        $person->assignRole(Role::CampusAmbassador->value);
        $code = ReferralCode::firstOrCreate(['user_id' => $person->id, 'organisation_id' => $organisation->id], ['code' => Str::lower(Str::random(8))]);
        app(RecordAuditEvent::class)->handle('chapter.ambassador_added', $organisation, [], ['user' => $person->id]);
        app(Notifier::class)->send($person, Category::Account, 'You are an ambassador for '.$organisation->name,
            'Share your link: '.url('/r/'.$code->code), '/organisations/'.$organisation->slug.'/chapter', 'See the leaderboard');

        return back()->with('status', 'ambassador-added');
    }

    /** The institution's participation report as CSV: monthly counts, no personal data. */
    public function export(Request $request, Organisation $organisation): StreamedResponse
    {
        $user = $this->user($request);
        abort_unless($organisation->type === OrganisationType::CampusChapter && ($organisation->isAdmin($user) || $user->can('staff')), 403);
        $rows = ChapterStats::participation($organisation);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Month', 'Sign-ups', 'Verified', 'Courses completed', 'Joined teams', 'Event attendance']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['month'], $r['signups'], $r['verified'], $r['coursesCompleted'], $r['inTeams'], $r['eventsAttended']]);
            }
            fclose($out);
        }, Str::slug($organisation->name).'-participation.csv', ['Content-Type' => 'text/csv']);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
