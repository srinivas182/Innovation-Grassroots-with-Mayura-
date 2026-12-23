<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Identity\Home\Home;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** S36 The Inbox tab (what is waiting for you) and the Me tab (your account, roles and help). */
class InboxController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $role = Home::roleFor($user);

        return Inertia::render('inbox', ['items' => ActionInbox::for($user, $role), 'roleLabel' => Home::LABELS[$role] ?? 'Member']);
    }

    public function me(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('profile');
        $role = Home::roleFor($user);

        return Inertia::render('me', [
            'person' => ['name' => $user->name, 'email' => $user->email, 'verified' => $user->verified_at !== null, 'headline' => $user->profile?->headline],
            'role' => $role,
            'roleLabel' => Home::LABELS[$role] ?? 'Member',
            'roles' => array_values(array_filter(array_map(fn (string $r): ?array => isset(Home::LABELS[$r]) ? ['value' => $r, 'label' => Home::LABELS[$r]] : null, $user->roleNames()))),
            'profileDone' => $user->profile?->completed_at !== null,
        ]);
    }
}
