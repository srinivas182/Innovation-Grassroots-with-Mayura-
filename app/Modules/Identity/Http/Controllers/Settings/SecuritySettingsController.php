<?php

namespace App\Modules\Identity\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Support\SocialProviders;
use App\Modules\Identity\Support\TwoStep;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Two-step login and signed-in devices. */
class SecuritySettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/security', [
            'twoStep' => [
                'enabled' => $user->two_step_enabled || TwoStep::isRequiredFor($user),
                'required' => TwoStep::isRequiredFor($user),
            ],
            'sessions' => $this->sessions($request, $user),
            // S20 Google and Facebook accounts the person can link for one-click sign-in.
            'social' => array_map(fn (string $p): array => [
                'provider' => $p,
                'label' => SocialProviders::ALL[$p],
                'linkedEmail' => $user->socialAccounts->firstWhere('provider', $p)?->email,
                'linked' => $user->socialAccounts->contains('provider', $p),
            ], SocialProviders::enabled()),
        ]);
    }

    public function updateTwoStep(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        if (! $data['enabled'] && TwoStep::isRequiredFor($user)) {
            return back()->withErrors(['enabled' => 'Two-step login is required for your role.']);
        }

        $before = ['two_step_enabled' => $user->two_step_enabled];
        $user->forceFill(['two_step_enabled' => $data['enabled']])->save();
        app(RecordAuditEvent::class)->handle('settings.two_step_changed', $user, $before, ['two_step_enabled' => $data['enabled']]);

        return back();
    }

    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        /** @var User $user */
        $user = $request->user();

        Auth::logoutOtherDevices($request->string('password')->toString());

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        app(RecordAuditEvent::class)->handle('settings.other_sessions_ended', $user);

        return back()->with('status', 'sessions-ended');
    }

    /** @return list<array{id: string, ip: string|null, agent: string, lastActive: string, current: bool}> */
    private function sessions(Request $request, User $user): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get()
            ->map(fn (\stdClass $s): array => [
                'id' => substr((string) $s->id, 0, 8),
                'ip' => $s->ip_address,
                'agent' => self::describeAgent((string) $s->user_agent),
                'lastActive' => Carbon::createFromTimestamp((int) $s->last_activity)->diffForHumans(),
                'current' => $s->id === $request->session()->getId(),
            ])->values()->all();
    }

    public static function describeAgent(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'unknown device',
        };

        return "{$browser} on {$os}";
    }
}
