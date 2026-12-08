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

    /** @return array<string, bool> The required checks; also used by Admin → Launch (S18.2). */
    public static function required(): array
    {
        return [
            'APP_ENV is production' => app()->environment('production'),
            'APP_DEBUG is off' => ! (bool) config('app.debug'),
            'APP_KEY is set' => filled(config('app.key')),
            'APP_URL uses https' => str_starts_with((string) config('app.url'), 'https://'),
            'Session cookies are secure only (SESSION_SECURE_COOKIE=true)' => (bool) config('session.secure'),
            'Session cookies are HTTP only' => (bool) config('session.http_only'),
            'Session cookies are same-site' => in_array(config('session.same_site'), ['lax', 'strict'], true),
            'FAKE_MESSAGES_LOG is off' => ! (bool) config('app.fake_messages_log'),
            'Password hashing uses at least 12 bcrypt rounds' => (int) config('hashing.bcrypt.rounds', 12) >= 12,
        ];
    }

    public function handle(): int
    {
        $failures = 0;
        foreach (self::required() as $label => $ok) {
            $this->line(($ok ? '<info>PASS</info> ' : '<error>FAIL</error> ').$label);
            $failures += $ok ? 0 : 1;
        }

        foreach (['whatsapp', 'sms', 'payments', 'kyc', 'ai', 'esignature', 'push'] as $integration) {
            if (config("integrations.{$integration}.driver") === 'fake') {
                $this->warn("WARN {$integration} still uses the test driver");
            }
        }

        $this->newLine();
        $this->line($failures === 0 ? '<info>All required checks passed.</info>' : "<error>{$failures} required checks failed.</error>");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
