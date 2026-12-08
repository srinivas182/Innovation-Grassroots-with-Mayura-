<?php

namespace App\Modules\Platform\Launch\Http;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staging demos: staff see the WhatsApp and SMS messages the fake driver would have sent (one-time
 * codes included), so a presenter can sign in and sign documents as the demo people. Only when the
 * fake messages log is on, never on production (security:check fails if the log is on there).
 */
class DemoInboxController extends Controller
{
    public const LIMIT = 30;

    public static function enabled(): bool
    {
        return (bool) config('app.fake_messages_log') && ! app()->environment('production');
    }

    public function index(): Response
    {
        abort_unless(self::enabled(), 404);
        Gate::authorize('staff');
        $file = storage_path('logs/fake-messages.log');
        $lines = is_file($file) ? array_slice(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -self::LIMIT) : [];
        $messages = [];
        foreach (array_reverse($lines) as $line) {
            $m = json_decode($line, true);
            if (is_array($m)) {
                $messages[] = ['to' => (string) ($m['to'] ?? ''), 'channel' => (string) ($m['channel'] ?? ''), 'body' => (string) ($m['body'] ?? '')];
            }
        }

        return Inertia::render('admin/demo-inbox', ['messages' => $messages]);
    }
}
