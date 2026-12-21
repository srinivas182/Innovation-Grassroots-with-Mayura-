<?php

namespace App\Modules\Identity\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Role switcher: choose which role's dashboard to see, and add another self-service role later. */
class RoleSettingsController extends Controller
{
    /** The sign-up choice that gives the student and founder roles together. */
    public const INNOVATOR = 'innovator';

    /** Where each newly added role starts. */
    private const START = [
        'innovator' => 'dashboard',
        'mentor' => 'mentorship.apply',
        'investor' => 'investing.onboarding',
        'idea_buyer' => 'ventures.idea-bank.profile',
        'organisation_admin' => 'ecosystem.organisations.index',
        'corporate_admin' => 'ecosystem.organisations.index',
        'service_provider' => 'ecosystem.provider.dashboard',
    ];

    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/roles', [
            'roles' => array_map(fn (string $r): array => [
                'value' => $r,
                'label' => Role::tryFrom($r)?->label() ?? $r,
            ], $user->roleNames()),
            'activeRole' => $user->active_role,
            'addable' => $this->addable($user),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['active_role' => ['required', Rule::in($user->roleNames())]]);

        $before = ['active_role' => $user->active_role];
        $user->forceFill($data)->save();
        app(RecordAuditEvent::class)->handle('settings.role_switched', $user, $before, $data);

        return back();
    }

    /** Adds a self-service role (mentor, investor and so on) and opens its first step. */
    public function add(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['role' => ['required', Rule::in(array_column($this->addable($user), 'value'))]], [
            'role.in' => 'That role cannot be added to your account.',
        ]);

        $added = $data['role'] === self::INNOVATOR ? [Role::Student->value, Role::Founder->value] : [$data['role']];
        foreach ($added as $role) {
            $user->assignRole($role);
        }
        $before = ['roles' => $user->roleNames(), 'active_role' => $user->active_role];
        $user->forceFill(['active_role' => end($added)])->save();
        app(RecordAuditEvent::class)->handle('settings.role_added', $user, $before, ['added' => $added]);
        // S26 Part B A role that works near students needs the Verified member check (once per person).
        TrustCheck::start($user);

        return to_route(self::START[$data['role']])->with('status', 'role-added');
    }

    /**
     * Self-service roles the person does not have yet. Under-18s may add only the student and founder roles.
     *
     * @return list<array{value: string, label: string}>
     */
    private function addable(User $user): array
    {
        $have = $user->roleNames();
        $minor = $user->date_of_birth !== null && Carbon::parse($user->date_of_birth)->age < 18;
        $options = [];

        if (! in_array(Role::Student->value, $have, true) || ! in_array(Role::Founder->value, $have, true)) {
            $options[] = ['value' => self::INNOVATOR, 'label' => 'Student / Innovator'];
        }
        foreach (Role::cases() as $role) {
            if ($minor || ! $role->isSelfService() || in_array($role, [Role::Student, Role::Founder], true) || in_array($role->value, $have, true)) {
                continue;
            }
            $options[] = ['value' => $role->value, 'label' => $role->label()];
        }

        return $options;
    }
}
