<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** SH-06 Privacy, consent and code of conduct. */
class ConsentController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $profile = Profile::firstOrCreate(['user_id' => $user->id]);

        return Inertia::render('settings/consent', [
            'optional' => collect(Consents::OPTIONAL)->map(fn (string $label, string $purpose): array => [
                'purpose' => $purpose, 'label' => $label, 'granted' => Consents::hasAccepted($user, $purpose),
            ])->values(),
            'fields' => collect(Consents::PROFILE_FIELDS)->map(fn (string $f): array => [
                'field' => $f, 'visibility' => $profile->privacy[$f] ?? 'members',
            ]),
            'conduct' => collect($user->roleNames())->map(fn (string $r): array => [
                'role' => $r, 'label' => Role::tryFrom($r)?->label() ?? $r,
                'accepted' => Consents::hasAccepted($user, Consents::conductPurpose($r)),
            ])->values(),
            'version' => Consents::VERSION,
            // S24 POPIA permission to hold their information, with when and which version.
            'data' => [
                'givenOn' => DataConsent::current($user)?->granted_at?->format('j M Y'),
                'version' => DataConsent::VERSION,
                'statement' => DataConsent::STATEMENT,
                'byGuardian' => $user->date_of_birth !== null && $user->date_of_birth->age < 18,
            ],
        ]);
    }

    public function updateConsent(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in(array_keys(Consents::OPTIONAL))],
            'granted' => ['required', 'boolean'],
        ]);
        Consents::set($this->user($request), $data['purpose'], (bool) $data['granted']);

        return back();
    }

    public function updatePrivacy(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (Consents::PROFILE_FIELDS as $field) {
            $rules['fields.'.$field] = ['required', Rule::in(Consents::VISIBILITY)];
        }
        $data = $request->validate(['fields' => ['required', 'array']] + $rules);

        $profile = Profile::firstOrCreate(['user_id' => $this->user($request)->id]);
        $before = ['privacy' => $profile->privacy];
        $profile->update(['privacy' => array_intersect_key($data['fields'], array_flip(Consents::PROFILE_FIELDS))]);
        app(RecordAuditEvent::class)->handle('privacy.fields_changed', $profile, $before, ['privacy' => $profile->privacy]);

        return back();
    }

    public function acceptConduct(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['role' => ['required', Rule::in($user->roleNames())]]);
        Consents::set($user, Consents::conductPurpose($data['role']), true);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
