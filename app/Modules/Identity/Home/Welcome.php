<?php

namespace App\Modules\Identity\Home;

use App\Models\User;

/**
 * S41c Three short screens the first time someone opens their home in a role: what this place is for, the one thing
 * to do first, and where help lives. Shown once per role; "Skip" counts as seen.
 */
final class Welcome
{
    /** @var array<string, list<array{title: string, body: string, href: string, action: string}>> */
    public const SCREENS = [
        'student' => [
            ['title' => 'Learn, team up, get a mentor', 'body' => 'Grassroots Enterprise helps you turn an idea into a business: short courses, a team, and a mentor who has done it before.', 'href' => '/learn', 'action' => 'See the courses'],
            ['title' => 'Start with your idea', 'body' => 'Mentors who match your idea show on your home page. Apply to one; they reply within 7 days.', 'href' => '/mentors/for-you', 'action' => 'Mentors for you'],
            ['title' => 'Everything waiting for you is in Inbox', 'body' => 'Questions from mentors, tasks and messages all land in Inbox. The red number tells you how many.', 'href' => '/inbox', 'action' => 'Open Inbox'],
        ],
        'founder' => [
            ['title' => 'Grow the venture, then raise', 'body' => 'Register your venture, build your pitch and data room, and show investors steady progress.', 'href' => '/ventures', 'action' => 'My ventures'],
            ['title' => 'A mentor first', 'body' => 'Ventures with a mentor are more ready to raise. Pick one who knows your sector.', 'href' => '/mentors/for-you', 'action' => 'Mentors for you'],
            ['title' => 'Investors’ questions come to Inbox', 'body' => 'Questions, signatures and milestones due all land in Inbox, with the next step on your home page.', 'href' => '/inbox', 'action' => 'Open Inbox'],
        ],
        'mentor' => [
            ['title' => 'Thank you for mentoring', 'body' => 'Teams see your profile once you finish Mentor onboarding in Learn and our team checks you.', 'href' => '/mentor/profile', 'action' => 'My profile'],
            ['title' => 'Say what you offer', 'body' => 'Hours, help and anything you ask in return. Teams compare offers before they apply.', 'href' => '/mentor/offer', 'action' => 'My offer'],
            ['title' => 'Each team has one workspace', 'body' => 'Plan, sessions, questions, money and files in one place. Approvals waiting for you show in Inbox.', 'href' => '/inbox', 'action' => 'Open Inbox'],
        ],
        'investor' => [
            ['title' => 'Back South African ventures', 'body' => 'Every listed venture has been reviewed by our team. Money is held by a registered escrow partner, never by us.', 'href' => '/investor/pitches', 'action' => 'See pitches'],
            ['title' => 'Two checks before you invest', 'body' => 'Your identity check and a short risk check keep you and the founders protected.', 'href' => '/investor/check', 'action' => 'Start the checks'],
            ['title' => 'Your portfolio in one place', 'body' => 'Updates, milestones and statements for everything you back.', 'href' => '/investor/portfolio', 'action' => 'My portfolio'],
        ],
        'organisation_admin' => [
            ['title' => 'Support founders at scale', 'body' => 'Run cohorts, add your mentors and see every team’s progress.', 'href' => '/organisations', 'action' => 'My organisation'],
            ['title' => 'Reports your funders need', 'body' => 'Jobs, revenue and goals, totals only, ready for your ESD report.', 'href' => '/organisations', 'action' => 'See reports'],
            ['title' => 'What needs you is in Inbox', 'body' => 'Applications and approvals land in Inbox.', 'href' => '/inbox', 'action' => 'Open Inbox'],
        ],
        'corporate_admin' => [
            ['title' => 'Find solutions from local founders', 'body' => 'Post a challenge, judge the entries and run pilots.', 'href' => '/challenges', 'action' => 'Challenges'],
            ['title' => 'Judge on your phone', 'body' => 'Score one criterion at a time. Other judges never see your scores.', 'href' => '/judging', 'action' => 'Judging'],
            ['title' => 'Pilots and suppliers', 'body' => 'Track pilots and build your supplier list from the winners.', 'href' => '/pilots', 'action' => 'Pilots'],
        ],
        'service_provider' => [
            ['title' => 'Founders need your skills', 'body' => 'Once our team checks your credentials, founders can find you and ask for quotes.', 'href' => '/provider', 'action' => 'My listing'],
            ['title' => 'Quotes in three steps', 'body' => 'Price, what it includes and how long it holds. Founders accept in the app.', 'href' => '/provider', 'action' => 'Quote requests'],
            ['title' => 'New requests come to Inbox', 'body' => 'You are also told by email.', 'href' => '/inbox', 'action' => 'Open Inbox'],
        ],
        'idea_buyer' => [
            ['title' => 'Buy ideas, fairly', 'body' => 'Read teasers in the Idea Bank, sign the NDA to see more, then make an offer.', 'href' => '/idea-bank', 'action' => 'Idea Bank'],
            ['title' => 'Get verified first', 'body' => 'Sellers only see offers from verified buyers.', 'href' => '/idea-bank/verify', 'action' => 'Get verified'],
            ['title' => 'Your deals in one place', 'body' => 'Offers, counter-offers and paperwork.', 'href' => '/idea-bank/deals', 'action' => 'My deals'],
        ],
        'campus_ambassador' => [
            ['title' => 'Bring your campus in', 'body' => 'Share your link; every student who joins counts for you.', 'href' => '/referrals', 'action' => 'My link'],
            ['title' => 'Run events', 'body' => 'Hackathons, talks and demo days for your campus.', 'href' => '/events/create', 'action' => 'Create an event'],
            ['title' => 'See how your campus ranks', 'body' => 'The leaderboard is on your home page.', 'href' => '/dashboard', 'action' => 'My home'],
        ],
        'guardian' => [
            ['title' => 'You keep your child safe here', 'body' => 'Children under 18 need your permission for mentors, terms and anything involving money.', 'href' => '/dashboard', 'action' => 'My children'],
            ['title' => 'Approvals come to you', 'body' => 'We tell you when something needs your yes. Nothing goes ahead without it.', 'href' => '/inbox', 'action' => 'Open Inbox'],
            ['title' => 'See each child’s journey', 'body' => 'Courses, team and mentor, step by step.', 'href' => '/dashboard', 'action' => 'My home'],
        ],
        'admin' => [
            ['title' => 'Operations at a glance', 'body' => 'Every queue with work waiting is on your home page and in Inbox.', 'href' => '/inbox', 'action' => 'Open Inbox'],
            ['title' => 'Checks first', 'body' => 'Identity, mentors, providers and ventures wait for your team.', 'href' => '/admin/verifications', 'action' => 'Verifications'],
            ['title' => 'Search goes everywhere', 'body' => 'Press Ctrl K to find any person, venture or idea.', 'href' => '/admin', 'action' => 'Admin'],
        ],
    ];

    /** @return list<array{title: string, body: string, href: string, action: string}>|null */
    public static function for(User $user, string $role): ?array
    {
        $key = match ($role) {
            'moderator' => 'admin',
            default => $role,
        };
        if (! isset(self::SCREENS[$key]) || in_array($key, self::seen($user), true)) {
            return null;
        }

        return self::SCREENS[$key];
    }

    public static function markSeen(User $user, string $role): void
    {
        $key = $role === 'moderator' ? 'admin' : $role;
        $user->forceFill(['welcomed_roles' => array_values(array_unique([...self::seen($user), $key]))])->save();
    }

    /** @return list<string> */
    private static function seen(User $user): array
    {
        return array_values(array_filter((array) ($user->welcomed_roles ?? []), 'is_string'));
    }
}
