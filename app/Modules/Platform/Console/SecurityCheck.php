<?php

namespace App\Modules\Platform\Console;

use Illuminate\Console\Command;

/**
 * S10.1 Checks the production settings that matter for security before go-live and after each
 * deploy. Fails (exit 1) if anything required is wrong; warns about integrations still on test drivers.
 */
class SecurityCheck extends Command
{
    protected $signature = 'security:check';

    protected $description = 'Check production security settings (debug off, HTTPS, secure cookies, no test-only switches)';

    public function handle(): int
    {
        $failures = 0;
        $check = function (bool $ok, string $label) use (&$failures): void {
            $this->line(($ok ? '<info>PASS</info> ' : '<error>FAIL</error> ').$label);
            $failures += $ok ? 0 : 1;
        };

        $check(app()->environment('production'), 'APP_ENV is production');
        $check(! (bool) config('app.debug'), 'APP_DEBUG is off');
        $check(filled(config('app.key')), 'APP_KEY is set');
        $check(str_starts_with((string) config('app.url'), 'https://'), 'APP_URL uses https');
        $check((bool) config('session.secure'), 'Session cookies are secure only (SESSION_SECURE_COOKIE=true)');
        $check((bool) config('session.http_only'), 'Session cookies are HTTP only');
        $check(in_array(config('session.same_site'), ['lax', 'strict'], true), 'Session cookies are same-site');
        $check(! (bool) config('app.fake_messages_log'), 'FAKE_MESSAGES_LOG is off');
        $check(! (bool) config('ventures.syndicates_enabled'), 'Syndicates stay off until Phase 2 (SYNDICATES_ENABLED=false)');
        $check((int) config('hashing.bcrypt.rounds', 12) >= 12, 'Password hashing uses at least 12 bcrypt rounds');

        foreach (['whatsapp', 'sms', 'payments', 'kyc', 'ai', 'esignature'] as $integration) {
            if (config("integrations.{$integration}.driver") === 'fake') {
                $this->warn("WARN {$integration} still uses the test driver");
            }
        }

        $this->newLine();
        $this->line($failures === 0 ? '<info>All required checks passed.</info>' : "<error>{$failures} required checks failed.</error>");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
