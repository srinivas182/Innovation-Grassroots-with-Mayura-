<?php

namespace Tests\Feature\Launch;

use App\Models\User;
use App\Modules\Platform\Launch\Health;
use App\Modules\Platform\Launch\Models\BackupRun;
use App\Modules\Platform\Launch\Models\StatusIncident;
use App\Modules\Platform\Launch\SentryScrubber;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;
use Tests\TestCase;

class GoLiveTest extends TestCase
{
    // A file database: the backup copies it with VACUUM INTO, which an in-memory database cannot do inside a transaction.
    use DatabaseMigrations;

    private string $database;

    protected function setUp(): void
    {
        $this->database = sys_get_temp_dir().'/grassroots-golive-'.getmypid().'.sqlite';
        touch($this->database);
        putenv('DB_DATABASE='.$this->database);
        $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $this->database;
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = ':memory:';
        @unlink($this->database);
    }

    public function test_the_health_check_reports_down_degraded_and_details_only_with_the_token(): void
    {
        config(['launch.health_token' => 'monitor-secret']);
        // No heartbeat and no backup yet: up, but degraded.
        $this->getJson('/health')->assertOk()->assertExactJson(['status' => 'degraded']);
        $this->getJson('/health?token=wrong')->assertJsonMissingPath('checks');
        $this->getJson('/health?token=monitor-secret')->assertOk()
            ->assertJsonPath('checks.database.ok', true)->assertJsonPath('checks.scheduler.ok', false)->assertJsonPath('checks.backup.ok', false);

        Cache::forever(Health::HEARTBEAT, now()->timestamp);
        BackupRun::create(['kind' => 'backup', 'status' => 'ok', 'path' => 'backups/x.zip', 'finished_at' => now()->subHours(2)]);
        $this->getJson('/health')->assertExactJson(['status' => 'ok']);

        $this->travel(30)->hours();
        $this->withHeader('X-Health-Token', 'monitor-secret')->getJson('/health')->assertJsonPath('checks.backup.ok', false);
    }

    public function test_backups_are_made_encrypted_tested_by_restoring_and_old_ones_pruned(): void
    {
        Storage::fake('backups');
        config(['launch.backup.disk' => 'backups', 'launch.backup.password' => 'long-backup-secret']);
        User::factory()->count(3)->create();
        Storage::disk('local')->put('private/documents/pitch.pdf', '%PDF-1.4 pitch');

        $this->artisan('backup:run')->assertSuccessful();
        $backup = BackupRun::where('kind', 'backup')->sole();
        Storage::disk('backups')->assertExists((string) $backup->path);
        $this->assertGreaterThan(0, $backup->bytes);

        // The archive cannot be read without the password.
        $copy = tempnam(sys_get_temp_dir(), 'bk');
        file_put_contents($copy, Storage::disk('backups')->get((string) $backup->path));
        $zip = new \ZipArchive;
        $zip->open($copy);
        $this->assertFalse($zip->getFromName('files/private/documents/pitch.pdf'));
        $zip->setPassword('long-backup-secret');
        $this->assertSame('%PDF-1.4 pitch', $zip->getFromName('files/private/documents/pitch.pdf'));
        $zip->close();
        unlink($copy);

        $this->artisan('backup:run --verify')->assertSuccessful()->expectsOutputToContain('3 people');
        $this->assertSame('ok', BackupRun::where('kind', 'verify')->sole()->status);

        // Fifteen days later the first backup is pruned once a newer good one exists.
        $this->travel(15)->days();
        $this->artisan('backup:run')->assertSuccessful();
        Storage::disk('backups')->assertMissing((string) $backup->path);
        $this->assertSame('pruned', $backup->fresh()?->status);

        // A demo reset wipes the run log but not the files: old archives are still removed by their date,
        // and BACKUP_KEEP_DAYS=0 (test servers) keeps only the newest.
        Storage::disk('backups')->put('backups/grassroots-orphan.zip', 'old');
        touch(Storage::disk('backups')->path('backups/grassroots-orphan.zip'), now()->subDays(30)->getTimestamp());
        config(['launch.backup.keep_days' => 0]);
        $this->travel(1)->minutes();
        $this->artisan('backup:run')->assertSuccessful();
        Storage::disk('backups')->assertMissing('backups/grassroots-orphan.zip');
        $this->assertCount(1, Storage::disk('backups')->files('backups'));
    }

    public function test_a_failed_backup_alerts_the_administrators(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        BackupRun::query()->delete();
        $this->artisan('backup:run --verify')->assertFailed();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $admin->id, 'title' => 'Backup restore test failed']);
    }

    public function test_staff_post_incidents_on_the_public_status_page(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->get('/status')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/status')->where('components.2.impact', 'ok'));
        $this->actingAs(User::factory()->create())->post('/admin/status/incidents', [])->assertForbidden();

        $this->actingAs($staff)->post('/admin/status/incidents', ['title' => 'Card payments failing', 'component' => 'payments', 'impact' => 'major', 'body' => 'Use EFT meanwhile.'])->assertSessionHasNoErrors();
        $this->get('/status')->assertInertia(fn (Assert $page) => $page->where('overall', 'major')->where('components.2.impact', 'major')->where('incidents.0.title', 'Card payments failing'));

        $incident = StatusIncident::sole();
        $this->actingAs($staff)->put("/admin/status/incidents/{$incident->id}", ['body' => 'Fixed by the gateway.', 'impact' => 'major', 'resolved' => true])->assertSessionHasNoErrors();
        $this->get('/status')->assertInertia(fn (Assert $page) => $page->where('components.2.impact', 'ok')->whereNot('incidents.0.resolved', null));
        $this->actingAs($staff)->get('/admin/status')->assertOk()->assertInertia(fn (Assert $page) => $page->has('checks.database'));
    }

    public function test_the_launch_check_lists_what_is_still_open(): void
    {
        $this->artisan('launch:check')->assertFailed()
            ->expectsOutputToContain('OPEN Every role signed off by the client (S11.1)')
            ->expectsOutputToContain('OPEN Error tracking on (SENTRY_LARAVEL_DSN)')
            ->expectsOutputToContain('DONE Testing tools switched off (UAT_ENABLED=false)');
    }

    public function test_personal_information_is_scrubbed_before_errors_leave(): void
    {
        $this->assertSame('No user [email] with mobile [phone], ID [id number], code ••••••', SentryScrubber::clean('No user thandi@example.co.za with mobile 0821234567, ID 9001015009087, code 482913'));
        if (! class_exists(Event::class)) {
            $this->markTestIncomplete('The Sentry SDK is not installed here; CI installs it from composer.lock.');
        }
        $event = Event::createEvent();
        $event->setRequest(['url' => '/x', 'cookies' => ['grassroots_session' => 'abc'], 'data' => ['password' => 'secret'], 'headers' => ['Cookie' => 'a', 'User-Agent' => 'Pixel'], 'query_string' => 'token=abc&page=2']);
        $event->setUser(UserDataBag::createFromUserIdentifier(42)->setEmail('thandi@example.co.za')->setIpAddress('41.1.2.3'));
        $exception = new ExceptionDataBag(new \RuntimeException('x'));
        $exception->setValue('Duplicate entry thandi@example.co.za');
        $event->setExceptions([$exception]);

        $clean = SentryScrubber::scrub($event);
        $this->assertSame(['url' => '/x', 'headers' => ['user-agent' => 'Pixel'], 'query_string' => 'token=[removed]&page=2'], $clean->getRequest());
        $this->assertSame(42, $clean->getUser()?->getId());
        $this->assertNull($clean->getUser()?->getEmail());
        $this->assertNull($clean->getUser()?->getIpAddress());
        $this->assertSame('Duplicate entry [email]', $clean->getExceptions()[0]->getValue());
        $this->assertSame(SentryScrubber::class, config('sentry.before_send')[0]);
    }
}
