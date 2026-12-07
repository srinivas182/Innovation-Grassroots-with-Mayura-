<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The under-18 learner invites a parent or guardian (PG-01 starts here). */
class GuardianInviteController extends Controller
{
    public const RELATIONSHIPS = ['mother', 'father', 'grandparent', 'legal_guardian', 'foster_parent', 'other_family'];

    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->status !== AccountStatus::PendingGuardian) {
            return to_route('dashboard');
        }

        $latest = GuardianConsent::where('minor_id', $user->id)->latest('id')->first();

        return Inertia::render('identity/pending-guardian', [
            'invitation' => $latest === null ? null : [
                'guardianName' => $latest->guardian_name,
                'mobile' => MobileNumber::mask($latest->guardian_mobile),
                'status' => $latest->status,
                'invitedAt' => $latest->invited_at->diffForHumans(),
            ],
            'relationships' => self::RELATIONSHIPS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->status === AccountStatus::PendingGuardian, 403);

        $request->merge(['guardian_mobile' => MobileNumber::normalise((string) $request->input('guardian_mobile')) ?? $request->input('guardian_mobile')]);
        $data = $request->validate([
            'guardian_name' => ['required', 'string', 'max:255'],
            'guardian_mobile' => ['required', 'regex:/^\+27[6-8]\d{8}$/', Rule::notIn([$user->mobile])],
            'relationship' => ['required', Rule::in(self::RELATIONSHIPS)],
            'channel' => ['nullable', Rule::in(['whatsapp', 'sms'])],
        ], [
            'guardian_mobile.regex' => 'Enter a South African mobile number, for example 082 123 4567.',
            'guardian_mobile.not_in' => 'Use your parent or guardian\'s own number, not yours.',
        ]);

        $recent = GuardianConsent::where('minor_id', $user->id)->where('invited_at', '>', now()->subMinutes(2))->exists();
        if ($recent) {
            return back()->withErrors(['guardian_mobile' => 'Please wait a couple of minutes before sending another invitation.']);
        }

        GuardianConsent::where('minor_id', $user->id)->where('status', GuardianConsent::INVITED)->update(['status' => GuardianConsent::DECLINED]);

        $token = Str::random(48);
        $consent = GuardianConsent::create([
            'minor_id' => $user->id,
            'guardian_name' => $data['guardian_name'],
            'guardian_mobile' => $data['guardian_mobile'],
            'relationship' => $data['relationship'],
            'token_hash' => hash('sha256', $token),
            'status' => GuardianConsent::INVITED,
            'invited_at' => now(),
        ]);

        $link = route('identity.guardian.show', $token);
        $firstName = Str::before($user->name, ' ');
        if (($data['channel'] ?? 'whatsapp') === 'sms') {
            app(SmsGateway::class)->send($data['guardian_mobile'], "{$firstName} has asked you to agree to their Grassroots Enterprise learning account. Open: {$link}");
        } else {
            app(WhatsAppGateway::class)->sendTemplate($data['guardian_mobile'], 'guardian_invitation', ['learner' => $firstName, 'link' => $link]);
        }

        app(RecordAuditEvent::class)->handle('guardian.invited', $consent, [], ['relationship' => $data['relationship']]);

        return back()->with('status', 'guardian-invited');
    }
}
