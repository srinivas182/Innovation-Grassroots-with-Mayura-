<?php

namespace App\Modules\Platform\Launch;

use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Launch\Models\UatReport;
use App\Modules\Platform\Messaging\Models\OutboundMessage;
use App\Modules\Platform\Models\UserNotification;
use Illuminate\Support\Facades\DB;

/**
 * S18.3 The daily hypercare picture for the first 14 days after go-live: who joined, whether the
 * site is healthy, what is stuck or failing, and what testers and the escrow partner disagree on.
 * Each section says plainly whether it needs attention, so the client can read it in a minute.
 */
class LaunchReport
{
    /** @return list<array{title: string, attention: bool, lines: list<string>}> */
    public static function build(): array
    {
        $since = now()->subDay();

        $signups = User::with('roles')->where('created_at', '>=', $since)->get();
        $byRole = [];
        foreach ($signups as $user) {
            foreach ($user->roleNames() ?: ['no role yet'] as $role) {
                $byRole[$role] = ($byRole[$role] ?? 0) + 1;
            }
        }
        ksort($byRole);

        $checks = Health::checks();
        $status = Health::status($checks);

        $failedJobs = DB::table('failed_jobs')->where('failed_at', '>=', $since)->count();
        $waiting = DB::table('jobs')->count();

        $uat = UatReport::whereIn('status', UatReport::UNRESOLVED)->get();
        $mismatches = EscrowPayment::whereNotNull('mismatch')->get();

        $versions = DeviceToken::whereNull('revoked_at')->where('last_used_at', '>=', now()->subDays(7))
            ->get()->groupBy(fn (DeviceToken $t): string => $t->platform.' '.($t->app_version ?? 'unknown'))->map->count()->sortKeysDesc();
        $outdated = DeviceToken::whereNull('revoked_at')->where('last_used_at', '>=', now()->subDays(7))->get()
            ->filter(fn (DeviceToken $t): bool => $t->app_version !== null && version_compare($t->app_version, (string) config('mobile.minimum_version'), '<'))->count();

        $held = UserNotification::whereNotNull('pending_channels')->count();
        $failedMessages = OutboundMessage::where('created_at', '>=', $since)->whereIn('status', ['failed', 'blocked'])->get()->groupBy('channel')->map->count();

        return [
            ['title' => 'Sign-ups in the last 24 hours', 'attention' => false,
                'lines' => $signups->isEmpty() ? ['Nobody new.'] : [$signups->count().' new people', ...array_map(fn (string $r, int $n): string => "{$r}: {$n}", array_keys($byRole), $byRole)]],
            ['title' => 'Health: '.$status, 'attention' => $status !== 'ok',
                'lines' => array_map(fn (string $k, array $c): string => ($c['ok'] ? 'OK  ' : 'FAIL ').ucfirst($k).': '.$c['detail'], array_keys($checks), $checks)],
            ['title' => 'Background work', 'attention' => $failedJobs > 0,
                'lines' => ["{$failedJobs} failed in the last 24 hours", "{$waiting} waiting in the queue"]],
            ['title' => 'Open problems from testers', 'attention' => $uat->where('severity', 'blocker')->isNotEmpty(),
                'lines' => $uat->isEmpty() ? ['None open.'] : $uat->take(10)->map(fn (UatReport $r): string => "[{$r->severity}] {$r->title}")->values()->all()],
            ['title' => 'Escrow payments that do not match the partner', 'attention' => $mismatches->isNotEmpty(),
                'lines' => $mismatches->isEmpty() ? ['All match.'] : $mismatches->take(10)->map(fn (EscrowPayment $p): string => $p->reference.': '.$p->mismatch)->values()->all()],
            ['title' => 'App versions in use (last 7 days)', 'attention' => $outdated > 0,
                'lines' => $versions->isEmpty() ? ['No phones yet.'] : [...$versions->map(fn (int $n, string $v): string => "{$v}: {$n}")->values()->all(), ...($outdated > 0 ? ["{$outdated} below the minimum version and will be asked to update"] : [])]],
            ['title' => 'Notifications', 'attention' => $failedMessages->isNotEmpty(),
                'lines' => ["{$held} held for quiet hours", ...($failedMessages->isEmpty() ? ['None failed in the last 24 hours.'] : $failedMessages->map(fn (int $n, string $ch): string => "{$n} {$ch} failed or blocked")->values()->all())]],
        ];
    }

    /** @param  list<array{title: string, attention: bool, lines: list<string>}>  $sections */
    public static function needsAttention(array $sections): int
    {
        return count(array_filter($sections, fn (array $s): bool => $s['attention']));
    }
}
