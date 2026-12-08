<?php

namespace App\Modules\Platform\Launch\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Launch\LaunchStages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S18.2 Admin → Launch: each stage's checks, the go-live date and who gets the daily hypercare report. */
class LaunchController extends Controller
{
    public const HYPERCARE_DAYS = 14;

    public function index(): Response
    {
        Gate::authorize('admin');
        $settings = self::settings();

        return Inertia::render('admin/launch', [
            'stages' => collect(LaunchStages::STAGES)->map(fn (string $label, string $key): array => [
                'key' => $key, 'label' => $label,
                'checks' => collect($key === 'open' ? LaunchStages::open() : LaunchStages::investing())->map(fn (bool $ok, string $l): array => ['label' => $l, 'ok' => $ok])->values(),
            ])->values(),
            'settings' => $settings,
            'demoInbox' => DemoInboxController::enabled(),
            'hypercare' => ['days' => self::HYPERCARE_DAYS, 'active' => self::inHypercare(), 'ends' => $settings['live_on'] === null ? null : now()->parse($settings['live_on'])->addDays(self::HYPERCARE_DAYS)->toDateString()],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'live_on' => ['nullable', 'date'],
            'report_to' => ['nullable', 'array', 'max:20'], 'report_to.*' => ['email', 'max:160'],
        ]);
        $before = self::settings();
        SiteSettings::set('launch', ['live_on' => $data['live_on'] ?? null, 'report_to' => array_values(array_unique($data['report_to'] ?? []))]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        app(RecordAuditEvent::class)->handle('launch.settings', $user, $before, self::settings());

        return back()->with('status', 'launch-saved');
    }

    /** @return array{live_on: string|null, report_to: list<string>} */
    public static function settings(): array
    {
        $s = SiteSettings::get('launch');

        return ['live_on' => isset($s['live_on']) ? (string) $s['live_on'] : null, 'report_to' => array_values(array_map('strval', (array) ($s['report_to'] ?? [])))];
    }

    /** The two weeks after go-live (decision 4). */
    public static function inHypercare(): bool
    {
        $live = self::settings()['live_on'];
        if ($live === null) {
            return false;
        }
        $start = now('Africa/Johannesburg')->parse($live, 'Africa/Johannesburg')->startOfDay();

        return now()->gte($start) && now()->lt($start->copy()->addDays(self::HYPERCARE_DAYS));
    }
}
