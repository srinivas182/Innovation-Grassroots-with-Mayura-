<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\EsdContribution;
use App\Modules\Identity\Enums\Role;
use App\Modules\Platform\Operations\OperationsOverview;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** S21.3 Administrator and moderator home: the queue in order (safeguarding first), platform figures and growth. */
final class StaffHome
{
    /** @return array<string, mixed> */
    public static function build(User $user, string $role): array
    {
        $o = OperationsOverview::build();
        $f = $o['figures'];
        $attention = $o['attention'];
        $overdue = count(array_filter($attention, fn (array $i): bool => $i['overdue']));
        $first = $attention[0] ?? null;
        $growth = Home::months(DB::table('users')->where('created_at', '>=', now()->startOfMonth()->subMonths(11))->pluck('created_at')->map(fn ($d): array => [$d, 1])->all());
        $base = (int) DB::table('users')->where('created_at', '<', now()->startOfMonth()->subMonths(11))->count();
        $running = $base;
        $total = array_map(function (float $v) use (&$running): float {
            return $running += $v;
        }, $growth['values']);
        $tones = ['green', 'blue', 'violet', 'amber', 'teal', 'rose'];
        /** @var Collection<string, int> $roleCounts */
        $roleCounts = $o['roles'];
        // QA GE-017 Every role, labelled as on the Operations page; the small ones grouped so the chart stays readable.
        $members = $roleCounts->except([Role::Admin->label(), Role::Moderator->label()]);
        $roles = $members->take(6);
        if ($members->count() > 6) {
            $roles->put('Other roles', (int) $members->slice(6)->sum());
        }

        return [
            'hero' => [
                'greeting' => Home::greeting($user),
                'subtitle' => count($attention) === 0 ? 'Every queue is clear.' : count($attention).' items need attention'.($overdue > 0 ? ', '.$overdue.' past target.' : '. None past target.'),
                'badges' => [$role === 'admin' ? 'Platform administrator' : 'Moderator'],
                'actions' => [Home::action('Operations', '/admin', true), Home::action('Cases', '/admin/cases')],
            ],
            'next' => $first === null
                ? ['label' => 'All clear', 'title' => 'Nothing waiting', 'text' => 'Check analytics or system status.', 'actions' => [Home::action('Analytics', '/admin/analytics', true)]]
                : ['label' => $first['safeguarding'] ? 'Safeguarding first' : 'Next in the queue', 'title' => $first['title'],
                    'text' => $first['queueLabel'].' · '.($first['overdue'] ? 'past its target' : 'due in '.self::hours($first['dueInHours'])), 'actions' => [Home::action('Open', $first['url'], true), Home::action('Whole queue', '/admin')]],
            'kpis' => [
                Home::kpi('People', number_format($f['people']), 'users', 'green', '+'.$f['newThisWeek'].' this week', ['trend' => array_slice($total, -8)]),
                Home::kpi('Listed ventures', (string) $f['listedVentures'], 'rocket', 'blue', 'Live on the platform'),
                Home::kpi('Raised (verified)', Home::rand($f['raised']), 'coin', 'violet', 'Revenue this month '.Home::rand(($f['revenueThisMonth'] ?? 0) / 100)),
                // QA E2E-29 Corporate and municipal ESD spend into platform ventures, platform-wide.
                Home::kpi('ESD spend recorded', Home::rand((int) EsdContribution::sum('amount')), 'brief', 'teal',
                    ($n = EsdContribution::count()).' contribution'.($n === 1 ? '' : 's').' by organisations'),
                Home::kpi('Open items', (string) count($attention), 'flag', 'amber', $overdue.' past target', ['chip' => $overdue > 0 ? ['text' => 'Overdue', 'tone' => 'red'] : ['text' => 'On time', 'tone' => 'green']]),
            ],
            'rows' => [
                ['widths' => [1.75, 1], 'panels' => [
                    ['type' => 'chart', 'title' => 'People on the platform', 'subtitle' => 'Total accounts, last 12 months', 'format' => 'number', 'labels' => $growth['labels'],
                        'series' => [['name' => 'People', 'values' => $total, 'tone' => 'green']], 'link' => ['label' => 'Analytics', 'href' => '/admin/analytics']],
                    ['type' => 'donut', 'title' => 'People by role', 'parts' => self::roleParts($roles->all(), $tones),
                        'center' => number_format($f['people']), 'sub' => 'people', 'note' => 'A person can hold more than one role.'],
                ]],
                ['panels' => [['type' => 'list', 'title' => 'Queues', 'link' => ['label' => 'Operations', 'href' => '/admin'], 'items' => array_map(fn (array $q): array => Home::item(
                    $q['queue'] === 'safeguarding' ? 'shield' : 'flag', $q['overdue'] > 0 ? 'red' : ($q['queue'] === 'safeguarding' ? 'amber' : 'blue'), $q['label'],
                    $q['count'].' open · target '.self::hours($q['target']).($q['overdue'] > 0 ? ' · '.$q['overdue'].' overdue' : ''), $q['oldestHours'].' h oldest', $q['url']), $o['queues']),
                    'empty' => 'Every queue is clear.']]],
            ],
            'attention' => array_map(fn (array $i): array => Home::item($i['safeguarding'] ? 'shield' : 'flag', $i['safeguarding'] ? 'red' : ($i['overdue'] ? 'red' : 'amber'), $i['title'],
                $i['queueLabel'].($i['overdue'] ? ' · past target' : ' · due in '.self::hours($i['dueInHours'])), null, $i['url']), array_slice($attention, 0, 10)),
        ];
    }

    /**
     * @param  array<string, int|string>  $roles
     * @param  list<string>  $tones
     * @return list<array{label: string, value: int, tone: string}>
     */
    private static function roleParts(array $roles, array $tones): array
    {
        $parts = [];
        foreach ($roles as $role => $n) {
            $parts[] = ['label' => (string) $role, 'value' => (int) $n, 'tone' => $tones[count($parts) % count($tones)]];
        }

        return $parts;
    }

    private static function hours(int $h): string
    {
        return $h >= 48 ? round($h / 24).' days' : $h.' h';
    }
}
