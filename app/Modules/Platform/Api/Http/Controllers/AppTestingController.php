<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S17.4 Testing the app before public listing (decision 3): staff save the TestFlight and Google Play
 * testing links, invite the pilot cohort and staff in one step, and see who is testing on which version.
 */
class AppTestingController extends Controller
{
    public function admin(): Response
    {
        Gate::authorize('admin');
        $devices = DeviceToken::whereNull('revoked_at')->where('last_used_at', '>=', now()->subDays(DeviceToken::IDLE_DAYS))->get();

        return Inertia::render('admin/app-testing', [
            'links' => self::links(),
            'testers' => DB::table('app_testers')->join('users', 'users.id', '=', 'app_testers.user_id')->orderByDesc('invited_at')->limit(200)
                ->get(['users.id', 'users.name', 'app_testers.source', 'app_testers.invited_at'])
                ->map(fn (object $t): array => ['name' => $t->name, 'source' => $t->source, 'invited' => substr((string) $t->invited_at, 0, 10),
                    'usingApp' => $devices->contains('user_id', $t->id)])->values(),
            'phones' => [
                'ios' => $devices->where('platform', 'ios')->count(), 'android' => $devices->where('platform', 'android')->count(),
                'versions' => $devices->groupBy(fn (DeviceToken $d): string => $d->app_version ?? 'unknown')->map->count()->sortKeys()->all(),
                'push' => $devices->whereNotNull('push_token')->where('push_enabled', true)->count(),
            ],
            'pilotPeople' => self::pilotUsers()->count(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'testflight' => ['nullable', 'url', 'starts_with:https://testflight.apple.com/'],
            'play' => ['nullable', 'url', 'starts_with:https://play.google.com/'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['testflight.starts_with' => 'Use the TestFlight public link (https://testflight.apple.com/join/…).', 'play.starts_with' => 'Use the Google Play testing link (https://play.google.com/apps/testing/…).']);
        SiteSettings::set('app_testing', $data);
        app(RecordAuditEvent::class)->handle('app_testing.links_saved', $this->staff($request), [], $data);

        return back()->with('status', 'app-testing-saved');
    }

    /** Invites everyone in a pilot cohort, and staff, who has not been invited yet. */
    public function invite(Request $request, Notifier $notifier): RedirectResponse
    {
        Gate::authorize('admin');
        $links = self::links();
        if ($links['testflight'] === null && $links['play'] === null) {
            return back()->withErrors(['testflight' => 'Add at least one testing link first.']);
        }
        $already = DB::table('app_testers')->pluck('user_id')->all();
        $people = self::pilotUsers()->map(fn (User $u): array => [$u, 'pilot'])
            ->merge(User::role(['admin', 'moderator'])->get()->map(fn (User $u): array => [$u, 'staff']))
            ->unique(fn (array $p): int => $p[0]->id)->reject(fn (array $p): bool => in_array($p[0]->id, $already, true));
        foreach ($people as [$user, $source]) {
            DB::table('app_testers')->insert(['user_id' => $user->id, 'source' => $source, 'invited_by' => $request->user()?->getAuthIdentifier(), 'invited_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $notifier->send($user, Category::Account, 'Help us test the Grassroots Enterprise app',
                'Before it is in the stores, try the iPhone or Android app and tell us what to fix. It takes two minutes to install.', '/app', 'Get the test app');
        }
        app(RecordAuditEvent::class)->handle('app_testing.invited', $this->staff($request), [], ['count' => $people->count()]);

        return back()->with('status', $people->count().' invited');
    }

    /** The tester's page: how to install the test app on their phone. */
    public function page(Request $request): Response
    {
        $invited = DB::table('app_testers')->where('user_id', $request->user()?->getAuthIdentifier())->exists();

        return Inertia::render('app-testing', ['links' => $invited || Gate::allows('staff') ? self::links() : null, 'invited' => $invited]);
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** @return array{testflight: string|null, play: string|null, note: string|null} */
    public static function links(): array
    {
        $s = SiteSettings::get('app_testing');

        return ['testflight' => $s['testflight'] ?? null, 'play' => $s['play'] ?? null, 'note' => $s['note'] ?? null];
    }

    /** @return Collection<int, User> */
    private static function pilotUsers(): Collection
    {
        $ids = CohortParticipant::whereIn('cohort_id', Cohort::where('is_pilot', true)->select('id'))->whereNotNull('user_id')->pluck('user_id');

        return User::whereIn('id', $ids)->get()->toBase();
    }
}
