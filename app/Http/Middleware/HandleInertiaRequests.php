<?php

namespace App\Http\Middleware;

use App\Modules\Identity\Home\NavContext;
use App\Modules\Identity\Support\CodeGenerator;
use App\Modules\Identity\Support\Industries;
use App\Modules\Identity\Support\SocialProviders;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Investing\Support\Fx;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Operations\ModuleSwitches;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'roles' => $request->user()?->roleNames() ?? [],
                'activeRole' => $request->user()?->active_role,
                'isStaff' => $request->user()?->can('staff') ?? false,
            ],
            // QA GE-037 Named so no page's own "counts" prop can replace it (the bell badge vanished on /admin/cases).
            'unread' => function () use ($request): ?array {
                $user = $request->user();

                return $user === null ? null : ['notifications' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count()];
            },
            // S21.1 The role being viewed, its menu targets and counters for things waiting.
            'nav' => fn (): ?array => $request->user() === null ? null : NavContext::for($request->user()),
            // S7-A2: switched-off modules are hidden from navigation.
            'modules' => fn () => ModuleSwitches::all(),
            // S25 Part A Industry names HQ runs, so every screen labels stored industries the same way.
            'industryLabels' => fn () => Industries::labels(),
            // S26 Part B The menu shrinks to the check, Help and Settings until HQ verifies the member.
            'trustBlocked' => fn (): bool => $request->user() !== null && TrustCheck::blocks($request->user()),
            // S11.1 The "Report a problem" button shows only on staging.
            'uat' => (bool) config('uat.enabled'),
            // Test servers only: the fixed one-time code, shown in a banner. Always null in production.
            'testCode' => CodeGenerator::fixedTestCode(),
            // S20 Google and Facebook buttons show only for providers with keys set.
            'socialProviders' => SocialProviders::enabled(),
            // S9-C2 investors who chose another currency see it beside the rand.
            'fx' => fn () => Fx::for($request->user()),
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
        ]);
    }
}
