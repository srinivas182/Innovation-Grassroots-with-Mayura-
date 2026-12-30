<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Campus;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\AmbassadorRewards;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Rewards\PayoutLine;
use App\Modules\Ecosystem\Rewards\PayoutRun;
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
use Illuminate\Validation\ValidationException;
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

    /** S61 An ambassador's link to one challenge: remembers who sent the visitor and opens the challenge. */
    public function challenge(Request $request, string $code, Challenge $challenge): RedirectResponse
    {
        $referral = ReferralCode::where('code', $code)->first();
        $response = redirect('/challenges/'.$challenge->slug);
        if ($referral === null || $request->user() !== null) {
            return $response;
        }

        return $response->withCookie(Cookie::make(ReferralCode::COOKIE, $referral->code, 60 * 24 * 30));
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
            // S61 Open challenges to share: the link signs people up through you and takes them to the challenge.
            'challenges' => $ambassador === null ? [] : Challenge::with('organisation:id,name', 'sponsor:id,name')->whereNotNull('published_at')
                ->where('opens_at', '<=', now())->where('closes_at', '>', now())->orderBy('closes_at')->limit(6)->get()
                ->map(fn (Challenge $c): array => ['title' => $c->title, 'host' => $c->organisation->name, 'sponsor' => $c->sponsor?->name, 'closes' => $c->closes_at->format('j M'),
                    'prize' => $c->prize_description, 'link' => url('/r/'.$ambassador->code.'/c/'.$c->slug)])->values(),
            // S22.4 Sponsor-funded rewards.
            'rewards' => self::rewards($organisation, $user, $admin, $ambassador),
        ]);
    }

    /** @return array<string, mixed> */
    private static function rewards(Organisation $organisation, User $user, bool $admin, ?ReferralCode $ambassador): array
    {
        $settings = AmbassadorRewards::settings($organisation);
        $out = [
            'enabled' => $settings->enabled, 'sponsor' => $settings->sponsor->name ?? $settings->sponsor_name, 'randPerPoint' => $settings->cents_per_point / 100,
            // S23.2 A linked sponsor organisation sets the rate and cap and sees the ambassadors who agreed.
            'linkedSponsor' => $settings->sponsor_organisation_id !== null,
            'cap' => $settings->monthly_cap, 'methods' => ChapterReward::METHODS,
            'settings' => $admin ? ['enabled' => $settings->enabled, 'sponsor_name' => $settings->sponsor_name ?? '', 'sponsor_email' => $settings->sponsor_email ?? '',
                'rand_per_point' => $settings->cents_per_point / 100, 'monthly_cap' => $settings->monthly_cap, 'default_method' => $settings->default_method] : null,
            'runs' => $admin ? PayoutRun::where('organisation_id', $organisation->id)->latest('month')->limit(12)->get()
                ->map(fn (PayoutRun $r): array => ['id' => $r->id, 'month' => $r->label(), 'status' => $r->status, 'total' => $r->total])->values() : [],
            'mine' => null,
        ];
        if ($ambassador !== null) {
            $now = now('Africa/Johannesburg');
            $month = AmbassadorRewards::monthPoints($organisation, $user->id, $now->copy()->startOfMonth(), $now->copy()->endOfMonth());
            [$amount, $capped] = AmbassadorRewards::amount($month['points'], $settings);
            $detail = PayoutDetail::where('user_id', $user->id)->first();
            $out['mine'] = [
                'month' => $month + ['amount' => $amount, 'capped' => $capped],
                'method' => $detail->method ?? $settings->default_method, 'account' => $detail?->maskedAccount(),
                'holder' => $detail->bank['holder'] ?? '', 'bank' => $detail->bank['bank'] ?? '',
                'shareWithSponsor' => $detail?->share_with_sponsor_at !== null,
                'statement' => PayoutLine::with('run')->where('user_id', $user->id)->whereHas('run', fn ($q) => $q->where('organisation_id', $organisation->id))
                    ->latest('id')->limit(12)->get()->map(fn (PayoutLine $l): array => [
                        'month' => $l->run->label(), 'points' => $l->points, 'amount' => $l->amount, 'capped' => $l->capped,
                        'method' => ChapterReward::METHODS[$l->method] ?? $l->method, 'status' => PayoutLine::STATUSES[$l->status] ?? $l->status,
                    ])->values(),
            ];
        }

        return $out;
    }

    public function addAmbassador(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($organisation->type === OrganisationType::CampusChapter && ($organisation->isAdmin($user) || $user->can('staff')), 403);
        $data = $request->validate(['email' => ['required', 'email', 'exists:users,email']], ['email.exists' => 'Ask them to join the platform first, then add them.']);
        $person = User::where('email', $data['email'])->firstOrFail();
        // S27 One campus ambassador a campus: a chapter has one ambassador at a time.
        $current = $organisation->members()->wherePivot('role', 'ambassador')->where('users.id', '!=', $person->id)->exists();
        $campus = Campus::where('organisation_id', $organisation->id)->first();
        if ($current || ($campus !== null && $campus->ambassador_id !== null && $campus->ambassador_id !== $person->id)) {
            throw ValidationException::withMessages(['email' => 'This campus already has an ambassador. HQ can release the campus under Campuses first.']);
        }
        if (Campus::where('ambassador_id', $person->id)->when($campus !== null, fn ($q) => $q->whereKeyNot($campus->id))->exists()) {
            throw ValidationException::withMessages(['email' => 'They are already the ambassador for another campus.']);
        }
        $campus?->update(['ambassador_id' => $person->id, 'ambassador_status' => Campus::ACTIVE, 'claimed_at' => now()]);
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
