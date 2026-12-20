<?php

namespace App\Modules\Platform\Launch;

use App\Modules\Platform\Launch\Models\BackupRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * S11.3 What uptime monitors and the status page check. Database and storage are critical: if
 * either fails the site is down. The rest degrade it: cache, a queue backlog, a silent scheduler,
 * or no good backup in the last 26 hours.
 */
class Health
{
    public const HEARTBEAT = 'launch.scheduler_heartbeat';

    public const CRITICAL = ['database', 'storage'];

    /** @return array<string, array{ok: bool, detail: string}> */
    public static function checks(): array
    {
        return [
            'database' => self::try(function (): string {
                DB::select('select 1');

                return 'Connected';
            }),
            'storage' => self::try(function (): string {
                $disk = Storage::disk('local');
                $disk->put('health-check.txt', (string) now()->timestamp);
                $disk->delete('health-check.txt');

                return 'Writable';
            }),
            'cache' => self::try(function (): string {
                Cache::put('launch.health', 1, 60);

                // QA E2E-57 Redis gives numbers back as strings, so compare the value, not the type.
                return (int) Cache::get('launch.health') === 1 ? 'Working' : throw new \RuntimeException('Cache did not return what was stored');
            }),
            'queue' => self::try(function (): string {
                if (config('queue.default') !== 'database') {
                    return 'Using '.config('queue.default');
                }
                $stuck = DB::table('jobs')->where('available_at', '<', now()->subMinutes(10)->timestamp)->whereNull('reserved_at')->count();
                $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

                return $stuck > 0 ? throw new \RuntimeException("{$stuck} jobs waiting more than 10 minutes") : "No backlog, {$failed} failed in 24 hours";
            }),
            'scheduler' => self::try(function (): string {
                $beat = Cache::get(self::HEARTBEAT);

                $beat = is_numeric($beat) ? (int) $beat : null;

                return $beat !== null && $beat >= now()->subMinutes(5)->timestamp ? 'Ran '.(now()->timestamp - $beat).' seconds ago' : throw new \RuntimeException('No run in the last 5 minutes');
            }),
            'backup' => self::try(function (): string {
                $last = BackupRun::lastGood('backup');
                if ($last === null || $last->finished_at === null || $last->finished_at->lt(now()->subHours((int) config('launch.backup.max_age_hours')))) {
                    throw new \RuntimeException('No good backup in the last '.config('launch.backup.max_age_hours').' hours');
                }

                return 'Last good backup '.$last->finished_at->diffForHumans();
            }),
            // QA E2E-25 The nightly restore test is shown too, so the status page agrees with the activity feed.
            'restore_test' => self::try(function (): string {
                $last = BackupRun::where('kind', 'verify')->whereIn('status', ['ok', 'failed'])->latest('id')->first();
                if ($last === null) {
                    return 'Not run yet';
                }
                if ($last->status === 'failed') {
                    throw new \RuntimeException('Last restore test failed '.$last->finished_at?->diffForHumans().': '.Str::limit((string) $last->message, 140));
                }

                return 'Last restore test passed '.$last->finished_at?->diffForHumans();
            }),
        ];
    }

    /**
     * @param  array<string, array{ok: bool, detail: string}>  $checks
     * @return 'ok'|'degraded'|'down'
     */
    public static function status(array $checks): string
    {
        foreach (self::CRITICAL as $key) {
            if (! $checks[$key]['ok']) {
                return 'down';
            }
        }

        return in_array(false, array_column($checks, 'ok'), true) ? 'degraded' : 'ok';
    }

    /** @return array{ok: bool, detail: string} */
    private static function try(callable $check): array
    {
        try {
            return ['ok' => true, 'detail' => (string) $check()];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }
}
