<?php

namespace App\Modules\Platform\Launch;

use App\Modules\Platform\Launch\Models\BackupRun;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * S11.3 Nightly backups of the database and uploads, kept for 14 days, and a restore test that
 * opens the newest backup and checks it holds the same tables and people as the live database.
 */
class Backups
{
    public function run(): BackupRun
    {
        $run = BackupRun::create(['kind' => 'backup', 'status' => 'running']);
        $work = $this->tempDir();
        try {
            $dump = $this->dump($work);
            $name = 'grassroots-'.now()->format('Y-m-d-His').'.zip';
            $zipPath = $work.'/'.$name;
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup archive.');
            }
            $this->add($zip, $dump, 'database/'.basename($dump));
            foreach ((array) config('launch.backup.folders') as $folder) {
                $root = Storage::disk('local')->path((string) $folder);
                if (is_dir($root)) {
                    foreach (Storage::disk('local')->allFiles((string) $folder) as $file) {
                        if (! str_starts_with($file, trim((string) config('launch.backup.path'), '/').'/')) {
                            $this->add($zip, Storage::disk('local')->path($file), 'files/'.$file);
                        }
                    }
                }
            }
            $zip->close();

            $target = trim((string) config('launch.backup.path'), '/').'/'.$name;
            $stream = fopen($zipPath, 'r');
            Storage::disk((string) config('launch.backup.disk'))->writeStream($target, $stream);
            is_resource($stream) && fclose($stream);
            $run->update(['status' => 'ok', 'path' => $target, 'bytes' => filesize($zipPath) ?: 0, 'finished_at' => now()]);
            $this->prune($target);
        } catch (Throwable $e) {
            $run->update(['status' => 'failed', 'message' => Str::limit($e->getMessage(), 900), 'finished_at' => now()]);
        } finally {
            $this->cleanup($work);
        }

        return $run;
    }

    public function verify(): BackupRun
    {
        $run = BackupRun::create(['kind' => 'verify', 'status' => 'running']);
        $work = $this->tempDir();
        try {
            $backup = BackupRun::lastGood('backup') ?? throw new RuntimeException('There is no backup to test.');
            $zipPath = $work.'/backup.zip';
            file_put_contents($zipPath, Storage::disk((string) config('launch.backup.disk'))->get((string) $backup->path));
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException('The backup archive cannot be opened.');
            }
            if (($password = config('launch.backup.password')) !== null) {
                $zip->setPassword((string) $password);
            }
            if (! $zip->extractTo($work.'/restore')) {
                throw new RuntimeException('The backup could not be extracted (wrong password?).');
            }
            $files = $zip->numFiles;
            $zip->close();
            $message = $this->restoreAndCompare($work.'/restore/database');
            $run->update(['status' => 'ok', 'path' => $backup->path, 'message' => $message.", {$files} files in the archive", 'finished_at' => now()]);
        } catch (Throwable $e) {
            $run->update(['status' => 'failed', 'message' => Str::limit($e->getMessage(), 900), 'finished_at' => now()]);
        } finally {
            $this->cleanup($work);
        }

        return $run;
    }

    /** Writes the live database to a file in $work and returns its path. */
    private function dump(string $work): string
    {
        $connection = (string) config('database.default');
        $config = (array) config("database.connections.{$connection}");
        switch ($config['driver'] ?? null) {
            case 'sqlite':
                $target = $work.'/database.sqlite';
                // VACUUM INTO makes a consistent copy while the app keeps running.
                DB::connection($connection)->statement('VACUUM INTO ?', [$target]);

                return $target;
            case 'mysql':
            case 'mariadb':
                $target = $work.'/database.sql';
                Process::env(['MYSQL_PWD' => (string) ($config['password'] ?? '')])->timeout(3600)->run([
                    'mysqldump', '--single-transaction', '--quick', '--routines', '--no-tablespaces',
                    '-h', (string) $config['host'], '-P', (string) $config['port'], '-u', (string) $config['username'],
                    '--result-file='.$target, (string) $config['database'],
                ])->throw();

                return $target;
            case 'pgsql':
                $target = $work.'/database.dump';
                Process::env(['PGPASSWORD' => (string) ($config['password'] ?? '')])->timeout(3600)->run([
                    'pg_dump', '--format=custom', '-h', (string) $config['host'], '-p', (string) $config['port'],
                    '-U', (string) $config['username'], '-f', $target, (string) $config['database'],
                ])->throw();

                return $target;
        }
        throw new RuntimeException('Backups support SQLite, MySQL and PostgreSQL.');
    }

    /**
     * Tables in this connection's own database. QA E2E-25: without naming the schema, MySQL lists every database the
     * user can see, so the restore database (which the same user can read) counted the live tables too (358 vs 179).
     */
    public static function tableCount(Connection $connection): int
    {
        $schema = $connection->getDriverName() === 'sqlite' ? null : $connection->getDatabaseName();

        return count($connection->getSchemaBuilder()->getTableListing($schema, false));
    }

    /** Restores the dump and compares its tables and number of people with the live database. */
    private function restoreAndCompare(string $dir): string
    {
        $dump = glob($dir.'/database.*')[0] ?? throw new RuntimeException('The backup has no database.');
        $live = DB::connection();
        $liveTables = self::tableCount($live);
        $liveUsers = $live->table('users')->count();

        if (str_ends_with($dump, '.sqlite')) {
            config(['database.connections.backup_verify' => ['driver' => 'sqlite', 'database' => $dump, 'prefix' => '', 'foreign_key_constraints' => false]]);
            $restored = DB::connection('backup_verify');
        } else {
            $name = (string) config('launch.backup.verify_connection') ?: throw new RuntimeException('The restore test has no empty database to restore into. Ask your technical team to set one up (see the deployment guide).');
            $config = (array) config("database.connections.{$name}");
            $command = str_ends_with($dump, '.sql')
                ? ['mysql', '-h', (string) $config['host'], '-P', (string) $config['port'], '-u', (string) $config['username'], (string) $config['database'], '-e', 'source '.$dump]
                : ['pg_restore', '--clean', '--if-exists', '--no-owner', '-h', (string) $config['host'], '-p', (string) $config['port'], '-U', (string) $config['username'], '-d', (string) $config['database'], $dump];
            Process::env(['MYSQL_PWD' => (string) ($config['password'] ?? ''), 'PGPASSWORD' => (string) ($config['password'] ?? '')])->timeout(3600)->run($command)->throw();
            $restored = DB::connection($name);
        }

        try {
            $tables = self::tableCount($restored);
            $users = $restored->table('users')->count();
        } finally {
            DB::purge($restored->getName());
        }
        // The backup is from last night, so people who joined since are allowed for; nobody may be missing.
        if ($tables !== $liveTables || $users > $liveUsers || $users === 0 && $liveUsers > 0) {
            throw new RuntimeException("The restored database does not match: {$tables} tables and {$users} people, live has {$liveTables} and {$liveUsers}.");
        }

        return "Restored {$tables} tables and {$users} people";
    }

    private function add(ZipArchive $zip, string $file, string $name): void
    {
        $zip->addFile($file, $name);
        if (($password = config('launch.backup.password')) !== null) {
            $zip->setEncryptionName($name, ZipArchive::EM_AES_256, (string) $password);
        }
    }

    /** Deletes backups older than the keep period, always keeping the newest good one. */
    /**
     * Deletes backups older than BACKUP_KEEP_DAYS, never the one just made. 0 keeps only the newest.
     * Archive files are pruned by their date as well as by the run log, because a demo reset wipes the log
     * but leaves the files on disk.
     */
    private function prune(string $keep): void
    {
        $keepFrom = now()->subDays(max(0, (int) config('launch.backup.keep_days')));
        $disk = Storage::disk((string) config('launch.backup.disk'));
        foreach (BackupRun::where('kind', 'backup')->where('status', 'ok')->where('finished_at', '<', $keepFrom)->get() as $old) {
            if ($old->path !== null && $old->path !== $keep) {
                $disk->delete($old->path);
                $old->update(['status' => 'pruned']);
            }
        }
        foreach ($disk->files(trim((string) config('launch.backup.path'), '/')) as $file) {
            if ($file !== $keep && str_ends_with($file, '.zip') && $disk->lastModified($file) < $keepFrom->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }

    private function tempDir(): string
    {
        $dir = storage_path('app/backup-work/'.Str::random(12));
        mkdir($dir, 0700, true);

        return $dir;
    }

    private function cleanup(string $dir): void
    {
        if (is_dir($dir)) {
            Process::run(['rm', '-rf', $dir]);
        }
    }
}
