<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_security_headers_and_a_csp_whose_nonce_is_on_every_script(): void
    {
        $this->seed(RolesSeeder::class);
        $response = $this->get('/')->assertOk();
        foreach (['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'strict-origin-when-cross-origin'] as $name => $value) {
            $response->assertHeader($name, $value);
        }
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
        preg_match("/'nonce-([^']+)'/", $csp, $nonce);
        $this->assertNotEmpty($nonce[1] ?? null);

        // Every executable script on the page carries the nonce (JSON-LD data blocks do not run).
        preg_match_all('/<script(?![^>]*application\/ld\+json)([^>]*)>/', (string) $response->getContent(), $scripts);
        $this->assertNotEmpty($scripts[1]);
        foreach ($scripts[1] as $attributes) {
            $this->assertStringContainsString('nonce="'.$nonce[1].'"', $attributes);
        }
        $this->assertNull($response->headers->get('Strict-Transport-Security'));
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_every_write_route_open_to_guests_is_rate_limited(): void
    {
        // Login limits itself per email and address inside its request; storage uploads need a signed URL.
        $allowed = ['login', 'storage/{path}'];
        $open = [];
        /** @var Route $route */
        foreach (app('router')->getRoutes() as $route) {
            if (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) === [] || in_array($route->uri(), $allowed, true)) {
                continue;
            }
            $middleware = array_filter($route->gatherMiddleware(), 'is_string');
            $signedIn = array_filter($middleware, fn (string $m): bool => str_starts_with($m, 'auth'));
            $limited = array_filter($middleware, fn (string $m): bool => str_starts_with($m, 'throttle'));
            if ($signedIn === [] && $limited === []) {
                $open[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }
        $this->assertSame([], $open, 'Guest write routes without a rate limit');
    }

    public function test_stored_files_are_named_from_their_content_not_the_uploaders_name(): void
    {
        Storage::fake('documents');
        config(['filesystems.documents_disk' => 'documents']);
        $user = User::factory()->create();
        $venture = Venture::create(['created_by' => $user->id, 'kind' => 'market_ready', 'name' => 'Lima', 'slug' => 'lima', 'stage' => 'pilot', 'status' => 'draft']);
        $storage = app(DocumentStorage::class);

        // Real files, so the type is read from the content as it is for a live upload.
        $real = function (string $name, string $content): UploadedFile {
            $path = (string) tempnam(sys_get_temp_dir(), 'up');
            file_put_contents($path, $content);

            return new UploadedFile($path, $name, null, null, true);
        };
        $pdf = $real('report.php', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
        $this->assertStringEndsWith('.pdf', $storage->store($pdf, $venture, $user)->path);
        $unknown = $real('shell.phtml', '<?php echo 1;');
        $this->assertStringEndsWith('.bin', $storage->store($unknown, $venture, $user)->path);
    }

    public function test_the_security_check_fails_outside_a_hardened_production_setup(): void
    {
        $this->artisan('security:check')->assertFailed();
        config(['app.debug' => false, 'app.url' => 'https://grassroots.example', 'session.secure' => true, 'session.same_site' => 'lax', 'app.fake_messages_log' => false,
            'ventures.syndicates_enabled' => false, 'hashing.bcrypt.rounds' => 12]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('security:check')->assertSuccessful();
    }
}
