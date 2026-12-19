<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Identity\Support\NextStep;
use App\Modules\Platform\Models\UserNotification;
use Illuminate\Support\Carbon;

/**
 * S21.2 The home dashboard for whichever role a person is viewing as. Every role returns the same shape,
 * so one page renders all twelve: a hero with the next step, four figure tiles, rows of panels,
 * "needs your attention" and recent activity. Builders only read; nothing here changes data.
 */
final class Home
{
    /** Which home to show when the saved role is missing or no longer held. Most specific first. */
    public const PRIORITY = ['admin', 'moderator', 'investor', 'mentor', 'founder', 'corporate_admin', 'organisation_admin',
        'service_provider', 'idea_buyer', 'campus_ambassador', 'guardian', 'student'];

    public const LABELS = [
        'admin' => 'Platform administrator', 'moderator' => 'Moderator', 'investor' => 'Investor', 'mentor' => 'Mentor',
        'founder' => 'Founder', 'student' => 'Learner', 'corporate_admin' => 'Corporate / Municipality', 'organisation_admin' => 'Support organisation',
        'service_provider' => 'Service provider', 'idea_buyer' => 'Idea buyer', 'campus_ambassador' => 'Campus ambassador', 'guardian' => 'Parent / Guardian',
    ];

    public static function roleFor(User $user): string
    {
        $roles = $user->roleNames();
        if ($user->active_role !== null && in_array($user->active_role, $roles, true) && isset(self::LABELS[$user->active_role])) {
            return $user->active_role;
        }
        foreach (self::PRIORITY as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return 'student';
    }

    /** @return array<string, mixed> */
    public static function build(User $user, ?string $role = null): array
    {
        $role ??= self::roleFor($user);
        $home = match ($role) {
            'investor' => InvestorHome::build($user),
            'founder' => FounderHome::build($user),
            'mentor' => MentorHome::build($user),
            'idea_buyer' => IdeaBuyerHome::build($user),
            'organisation_admin', 'corporate_admin' => OrganisationHome::build($user, $role === 'corporate_admin'),
            'service_provider' => ProviderHome::build($user),
            'guardian' => GuardianHome::build($user),
            'campus_ambassador' => AmbassadorHome::build($user),
            'admin', 'moderator' => StaffHome::build($user, $role),
            default => LearnerHome::build($user),
        };

        // Account steps (profile, identity check) come before anything a role asks for.
        $gate = NextStep::for($user);
        if (in_array($gate['href'], [route('identity.profile.show', absolute: false), route('identity.verification.show', absolute: false)], true)) {
            $home['next'] = ['label' => 'First, your account', 'title' => $gate['title'], 'text' => $gate['description'], 'actions' => [self::action($gate['action'], $gate['href'], true)]];
        }

        return $home + ['role' => $role, 'roleLabel' => self::LABELS[$role] ?? 'Member', 'activity' => self::activity($user)];
    }

    public static function greeting(User $user): string
    {
        $hour = (int) now('Africa/Johannesburg')->format('G');
        $part = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

        // QA GE-038 First names only for people; an account named like "Platform Admin" is greeted by its whole name.
        $first = (string) strtok($user->name, ' ');
        $name = in_array(strtolower($first), ['platform', 'demo', 'team', 'the', 'admin', 'support'], true) ? $user->name : $first;

        return $part.', '.$name;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function kpi(string $label, string $value, string $icon, string $tone, ?string $sub = null, array $extra = []): array
    {
        return ['label' => $label, 'value' => $value, 'icon' => $icon, 'tone' => $tone, 'sub' => $sub] + $extra;
    }

    /** @return array<string, mixed> */
    public static function item(string $icon, string $tone, string $title, ?string $text = null, ?string $meta = null, ?string $href = null): array
    {
        return ['icon' => $icon, 'tone' => $tone, 'title' => $title, 'text' => $text, 'meta' => $meta, 'href' => $href];
    }

    /** @return array{label: string, href: string, primary?: bool} */
    public static function action(string $label, string $href, bool $primary = false): array
    {
        return ['label' => $label, 'href' => $href, 'primary' => $primary];
    }

    public static function rand(int|float|null $amount): string
    {
        return 'R'.number_format((float) ($amount ?? 0), 0, '.', ' ');
    }

    /** R1.2m, R85k: for tight tiles. */
    public static function short(int|float|null $amount): string
    {
        $a = (float) ($amount ?? 0);

        return match (true) {
            $a >= 1_000_000 => 'R'.rtrim(rtrim(number_format($a / 1_000_000, 1, '.', ''), '0'), '.').'m',
            $a >= 10_000 => 'R'.round($a / 1000).'k',
            default => self::rand($a),
        };
    }

    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(implode('', array_map(fn (string $w): string => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
    }

    /** A stable colour per name, so a venture keeps its colour everywhere. */
    public static function tone(string $name): string
    {
        $tones = ['green', 'orange', 'blue', 'violet', 'amber', 'teal', 'rose'];

        return $tones[abs(crc32($name)) % count($tones)];
    }

    public static function ago(?Carbon $at): ?string
    {
        return $at?->diffForHumans(short: true);
    }

    /**
     * Twelve monthly buckets ending this month: labels and the sum per month of $rows (date => value).
     *
     * @param  iterable<array{0: Carbon|string|null, 1: int|float}>  $rows
     * @return array{labels: list<string>, values: list<float>}
     */
    public static function months(iterable $rows, bool $cumulative = false, int $count = 12): array
    {
        $start = now()->startOfMonth()->subMonths($count - 1);
        $values = array_fill(0, $count, 0.0);
        foreach ($rows as [$date, $value]) {
            if ($date === null) {
                continue;
            }
            $d = $date instanceof Carbon ? $date : Carbon::parse($date);
            $i = ($d->year - $start->year) * 12 + $d->month - $start->month;
            if ($i < 0) {
                $values[0] += $cumulative ? $value : 0;
            } elseif ($i < $count) {
                $values[$i] += $value;
            }
        }
        if ($cumulative) {
            $run = 0.0;
            foreach ($values as $i => $v) {
                $values[$i] = $run += $v;
            }
        }
        $labels = [];
        for ($i = 0; $i < $count; $i++) {
            $labels[] = $start->copy()->addMonths($i)->format('M');
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /** @return list<array<string, mixed>> */
    private static function activity(User $user): array
    {
        return UserNotification::where('user_id', $user->id)->latest('id')->limit(5)->get()
            ->map(fn (UserNotification $n): array => self::item(self::categoryIcon((string) $n->getRawOriginal('category')), $n->read_at === null ? 'green' : 'slate',
                $n->title, $n->body === null ? null : mb_strimwidth($n->body, 0, 90, '…'), self::ago($n->created_at), $n->action_url))
            ->values()->all();
    }

    private static function categoryIcon(string $category): string
    {
        return match ($category) {
            'mentoring' => 'star', 'ventures' => 'rocket', 'funding' => 'coin', 'applications' => 'doc', 'messages' => 'msg', 'account' => 'shield', 'safeguarding' => 'shield',
            default => 'bell',
        };
    }
}
