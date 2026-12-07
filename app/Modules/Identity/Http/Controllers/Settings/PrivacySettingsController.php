<?php

namespace App\Modules\Identity\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Models\AuditEvent;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** POPIA right of access: download a copy of your own data. */
class PrivacySettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/privacy');
    }

    public function download(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('profile');

        app(RecordAuditEvent::class)->handle('privacy.data_downloaded', $user);

        $export = [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only([
                'name', 'email', 'mobile', 'date_of_birth', 'status', 'active_role', 'two_step_enabled',
                'low_data_mode', 'preferred_channel', 'created_at', 'terms_accepted_at',
            ]),
            'roles' => $user->roleNames(),
            'profile' => $user->profile?->only([
                'headline', 'bio', 'province', 'languages', 'interests', 'skills', 'expertise', 'sectors',
                'organisation_type', 'organisation_name', 'completed_at',
            ]),
            'activity' => AuditEvent::query()
                ->where('actor_id', $user->id)
                ->latest('id')->limit(500)
                ->get(['action', 'created_at', 'ip_address'])
                ->toArray(),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'grassroots-enterprise-my-data-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json'],
        );
    }
}
