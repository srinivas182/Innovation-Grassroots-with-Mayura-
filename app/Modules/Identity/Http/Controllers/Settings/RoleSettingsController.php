<?php

namespace App\Modules\Identity\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Role switcher: choose which role's dashboard to see. */
class RoleSettingsController extends Controller
{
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
}
