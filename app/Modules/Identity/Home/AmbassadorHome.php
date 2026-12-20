<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\AmbassadorRewards;
use App\Modules\Ecosystem\Support\ChapterStats;

/** S21.3 Campus ambassador home: your link, your rank on the chapter leaderboard, badges and chapter events. */
final class AmbassadorHome
{
    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $code = ReferralCode::with('organisation')->where('user_id', $user->id)->whereNotNull('organisation_id')->first();
        $chapter = $code?->organisation;
        if (! $chapter instanceof Organisation) {
            return [
                'hero' => ['greeting' => Home::greeting($user), 'subtitle' => 'A chapter administrator adds you as an ambassador.', 'badges' => [], 'actions' => [Home::action('Invite people', '/referrals', true)]],
                'next' => ['label' => 'Your next step', 'title' => 'Ask your chapter to add you', 'text' => 'Once added, your chapter link and the leaderboard appear here.', 'actions' => [Home::action('Invite people', '/referrals', true)]],
                'kpis' => [], 'rows' => [], 'attention' => [],
            ];
        }
        $board = ChapterStats::leaderboard($chapter);
        usort($board, fn (array $a, array $b): int => $b['points'] <=> $a['points']);
        $me = collect($board)->search(fn (array $r): bool => $r['code'] === $code->code);
        $mine = $me === false ? ['signups' => 0, 'courses' => 0, 'events' => 0, 'points' => 0, 'badges' => []] : $board[$me];
        $link = url('/r/'.$code->code);
        $base = '/organisations/'.$chapter->slug.'/chapter';
        $events = Event::where('organisation_id', $chapter->id)->whereNotNull('published_at')->where('starts_at', '>', now())->orderBy('starts_at')->limit(3)->get();
        $ahead = $me !== false && $me > 0 ? $board[$me - 1]['points'] - $mine['points'] : null;

        return [
            'hero' => [
                'greeting' => Home::greeting($user), 'title' => $chapter->name, 'initials' => Home::initials($chapter->name), 'tone' => Home::tone($chapter->name),
                'subtitle' => 'Share your link: every verified sign-up, finished course and chapter event earns points.',
                'badges' => array_merge(['Rank '.($me === false ? '–' : $me + 1).' of '.count($board)], $mine['badges']),
                'actions' => [Home::action('Chapter and leaderboard', $base, true), Home::action('Invite people', '/referrals')],
                'copy' => $link,
            ],
            'next' => ['label' => 'Your next step', 'title' => $ahead !== null ? $ahead.' points to move up a place' : ($me === 0 && count($board) > 1 ? 'You lead the chapter. Keep going!' : 'Share your link today'),
                'text' => 'One verified sign-up is 10 points. Post your link in your class WhatsApp group.', 'actions' => [Home::action('Copy my link', $link, true), Home::action('Leaderboard', $base)]],
            'kpis' => [
                // QA E2E-47 The same reward rule as the chapter page: sponsor-funded rewards when switched on, otherwise points and badges.
                Home::kpi('Points', (string) $mine['points'], 'star', 'amber', ($reward = AmbassadorRewards::settings($chapter))->enabled
                    ? 'Earn R'.rtrim(rtrim(number_format($reward->cents_per_point / 100, 2, '.', ''), '0'), '.').' a point, up to R'.number_format((int) $reward->monthly_cap, 0, '.', ' ').' a month'
                    : 'Points and badges only'),
                Home::kpi('Verified sign-ups', (string) $mine['signups'], 'users', 'green', '10 points each'),
                Home::kpi('Courses finished', (string) $mine['courses'], 'book', 'blue', 'By people you brought · 5 points each'),
                Home::kpi('Event attendance', (string) $mine['events'], 'calendar', 'violet', 'Chapter events · 3 points each'),
            ],
            'rows' => [['widths' => [1.3, 1], 'panels' => [
                ['type' => 'leaderboard', 'title' => 'Chapter leaderboard', 'subtitle' => 'Points: sign-ups, courses and events', 'columns' => ['Ambassador', 'Sign-ups', 'Courses', 'Events', 'Points'],
                    'board' => array_map(fn (array $r, int $i): array => ['rank' => $i + 1, 'name' => $r['name'], 'initials' => Home::initials($r['name']), 'tone' => Home::tone($r['name']),
                        'cells' => [(string) $r['signups'], (string) $r['courses'], (string) $r['events']], 'points' => $r['points'], 'me' => $r['code'] === $code->code], array_slice($board, 0, 8), array_keys(array_slice($board, 0, 8))),
                ],
                ['type' => 'list', 'title' => 'Chapter events', 'items' => $events->map(fn (Event $e): array => Home::item('calendar', 'blue', $e->title,
                    $e->starts_at->copy()->setTimezone('Africa/Johannesburg')->format('D j M, H:i'), '3 pts', '/events/'.$e->slug))->all(), 'empty' => 'No chapter events coming up.'],
            ]]],
            'attention' => [],
        ];
    }
}
