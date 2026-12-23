<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Platform\Models\SafeguardingCase;

/**
 * S21.3 Parent or guardian home: each child linked to this guardian's mobile number, their consent status and
 * learning. Consent itself is still given or withdrawn on the private guardian page, after a code to the phone.
 */
final class GuardianHome
{
    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $mobile = $user->mobile ? MobileNumber::normalise((string) $user->mobile) : null;
        $consents = $mobile === null ? collect() : GuardianConsent::with('minor:id,name,date_of_birth')->where('guardian_mobile', $mobile)->latest('id')->get()->unique('minor_id');
        $children = $consents->map(function (GuardianConsent $c): array {
            $child = $c->minor;
            $courses = Enrollment::where('user_id', $child->id)->count();
            $team = Team::whereHas('members', fn ($q) => $q->where('users.id', $child->id))->first();

            return ['consent' => $c, 'child' => $child, 'courses' => $courses,
                'finished' => Enrollment::where('user_id', $child->id)->whereNotNull('completed_at')->count(),
                'lessons' => LessonProgress::where('user_id', $child->id)->whereNotNull('completed_at')->where('completed_at', '>=', now()->startOfWeek())->count(),
                'certificates' => Certificate::where('user_id', $child->id)->count(), 'team' => $team,
                'mentored' => $team !== null && Mentorship::where('team_id', $team->id)->where('status', 'active')->exists()];
        });
        $pending = $consents->filter(fn (GuardianConsent $c): bool => $c->status !== GuardianConsent::CONSENTED);

        return [
            'hero' => [
                'greeting' => Home::greeting($user),
                'subtitle' => $children->isEmpty() ? 'When your child adds your mobile number, they appear here.' : 'Your child learns business skills with checked mentors. Sessions with under-18s are logged.',
                'badges' => ['POPIA: you are in control'],
                'actions' => [Home::action('How we keep children safe', '/p/child-safety', true), Home::action('Report a concern', '/support')],
            ],
            'next' => $pending->isNotEmpty()
                ? ['label' => 'Needs you', 'title' => 'Give consent for '.strtok($pending->first()->minor->name, ' '), 'text' => 'Open the private link in the WhatsApp or SMS we sent you. You confirm it is you with a code.',
                    'actions' => [Home::action('Help with the link', '/support', true)]]
                : ['label' => 'All set', 'title' => $children->isEmpty() ? 'Nothing to do yet' : 'Consent is in place', 'text' => 'You can withdraw it at any time from your private guardian link; the account pauses straight away.',
                    'actions' => [Home::action('Privacy notice', '/privacy', true)]],
            'kpis' => [
                Home::kpi('Children linked', (string) $children->count(), 'users', 'green', $pending->count().' waiting for your consent'),
                Home::kpi('Lessons this week', (string) $children->sum('lessons'), 'book', 'blue', 'Across all your children'),
                Home::kpi('Certificates', (string) $children->sum('certificates'), 'star', 'violet', 'Earned from free courses'),
                Home::kpi('Mentor sessions', $children->contains('mentored', true) ? 'Logged' : '–', 'shield', 'amber', 'Mentors are identity and background checked'),
            ],
            'rows' => [['panels' => [[
                'type' => 'list', 'title' => 'Your children', 'items' => $children->map(fn (array $c): array => Home::item('heart',
                    $c['consent']->status === GuardianConsent::CONSENTED ? 'green' : 'amber', $c['child']->name,
                    ucfirst((string) $c['consent']->status).' · '.$c['courses'].' courses ('.$c['finished'].' finished) · '.$c['certificates'].' certificates'.($c['team'] ? ' · team '.$c['team']->name : ''),
                    $c['consent']->consented_at ? 'Consent '.$c['consent']->consented_at->format('j M Y') : null, '/my-children/'.$c['consent']->id))->values()->all(),
                'empty' => 'No child has linked your number yet.',
            ]]]],
            // QA E2E-53 An open safety review about a child shows here too, without its details.
            'attention' => [...SafeguardingCase::where('kind', 'safeguarding')->where('involves_minor', true)->whereIn('status', SafeguardingCase::ACTIVE)
                ->where(fn ($q) => $q->whereIn('reporter_id', $consents->pluck('minor_id'))->orWhereIn('other_party_id', $consents->pluck('minor_id')))
                ->latest('id')->get()->filter(fn (SafeguardingCase $c): bool => $c->guardiansToTell() !== [] && $c->guardiansToTell()[0][0]->id === $user->id)
                ->map(fn (SafeguardingCase $c): array => Home::item('shield', 'red', 'Safety review open for '.strtok((string) $c->child()?->name, ' '),
                    'Our safeguarding team is looking into a concern and will contact you. Your child is not in trouble.', 'Opened '.$c->created_at->format('j M Y'), '/support'))->values()->all(),
                ...$pending->map(fn (GuardianConsent $c): array => Home::item('shield', 'red', strtok($c->minor->name, ' ').'’s account waits for your consent',
                    'Open the private link we sent to your phone', Home::ago($c->invited_at)))->values()->all()],
        ];
    }

    /**
     * S41c A journey for each child, so a parent sees where they are at a glance: consent, first course, a certificate,
     * a team, a mentor, and an agreed plan.
     *
     * @return list<array{title: string, steps: list<string>, current: int, href: string}>
     */
    public static function journeys(User $user): array
    {
        $mobile = $user->mobile ? MobileNumber::normalise((string) $user->mobile) : null;
        if ($mobile === null) {
            return [];
        }
        $out = [];
        foreach (GuardianConsent::with('minor:id,name')->where('guardian_mobile', $mobile)->latest('id')->get()->unique('minor_id') as $c) {
            $child = $c->minor;
            $team = Team::whereHas('members', fn ($q) => $q->where('users.id', $child->id))->first();
            $mentored = $team !== null && Mentorship::where('team_id', $team->id)->where('status', 'active')->exists();
            $done = [
                $c->status === GuardianConsent::CONSENTED,
                Enrollment::where('user_id', $child->id)->exists(),
                Certificate::where('user_id', $child->id)->exists(),
                $team !== null,
                $mentored,
                $team !== null && TeamPlan::where('team_id', $team->id)->whereNotNull('team_signed_at')->whereNotNull('mentor_signed_at')->exists(),
            ];
            $current = array_search(false, $done, true);
            $out[] = ['title' => strtok($child->name, ' ').'’s journey', 'steps' => ['Your consent', 'First course', 'Certificate', 'In a team', 'Has a mentor', 'Plan agreed'],
                'current' => $current === false ? count($done) : (int) $current, 'href' => '/my-children/'.$c->id];
        }

        return $out;
    }
}
