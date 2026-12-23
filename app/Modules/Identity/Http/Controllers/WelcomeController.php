<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Home\Home;
use App\Modules\Identity\Home\Welcome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** S41c The welcome for the current role was finished or skipped: do not show it again. */
class WelcomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Welcome::markSeen($user, Home::roleFor($user));

        return back();
    }
}
