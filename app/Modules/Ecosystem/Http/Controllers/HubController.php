<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Identity\Actions\RegisterUser;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Messaging\GuardedMessaging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S7-B2 Assisted sign-up at community hubs. ★ Hub staff never see, choose or store a password:
 * the person sets their own from a WhatsApp or SMS link that expires in 72 hours.
 */
class HubController extends Controller
{
    public const LINK_HOURS = 72;

    public const NO_EMAIL_DOMAIN = 'assisted.invalid';

    public function show(Request $request, Organisation $organisation): Response
    {
        $this->hubStaff($request, $organisation);

        return Inertia::render('organisations/assist', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name, 'province' => $organisation->province],
            'assisted' => User::where('assisted_organisation_id', $organisation->id)->latest()->limit(50)->get()->map(fn (User $u): array => [
                'id' => $u->id, 'name' => $u->name, 'mobile' => $u->mobile === null ? null : MobileNumber::mask($u->mobile),
                'done' => $u->password_set_at !== null, 'at' => $u->created_at?->format('j M H:i'),
            ]),
            'provinces' => Province::options(),
        ]);
    }

    public function store(Request $request, Organisation $organisation, RegisterUser $register): RedirectResponse
    {
        $staff = $this->hubStaff($request, $organisation);
        $request->merge(['mobile' => MobileNumber::normalise((string) $request->input('mobile')) ?? $request->input('mobile')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'regex:/^\+27[6-8]\d{8}$/', 'unique:users,mobile'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'date_of_birth' => ['required', 'date', 'before:-10 years', 'after:-100 years'],
            'province' => ['required', 'string', 'max:40'],
            'role' => ['required', Rule::in(['student', 'founder'])],
            'consent' => ['accepted'],
        ], ['mobile.unique' => 'This number already has an account. Help them sign in instead.', 'consent.accepted' => 'The person must agree to you creating the account for them.']);

        $mobile = (string) $data['mobile'];
        $user = $register->handle([
            'name' => $data['name'], 'email' => $data['email'] ?? ltrim($mobile, '+').'@'.self::NO_EMAIL_DOMAIN, 'mobile' => $mobile,
            'date_of_birth' => $data['date_of_birth'], 'roles' => [$data['role']],
            // A long random password nobody knows; the person replaces it from the link.
            'password' => Str::random(64),
        ]);
        $user->update(['assisted_by' => $staff->id, 'assisted_organisation_id' => $organisation->id]);
        $user->profile?->update(['province' => $data['province']]);
        app(RecordAuditEvent::class)->handle('user.assisted_signup', $user, [], ['hub' => $organisation->id, 'by' => $staff->id]);
        $this->sendLink($user, $organisation);

        return back()->with('status', 'assisted-created');
    }

    public function resend(Request $request, Organisation $organisation, User $person): RedirectResponse
    {
        $this->hubStaff($request, $organisation);
        abort_unless($person->assisted_organisation_id === $organisation->id && $person->password_set_at === null, 403);
        $this->sendLink($person, $organisation);

        return back()->with('status', 'link-sent');
    }

    /** The person's own page from the link: choose a password. */
    public function welcome(User $user): Response|RedirectResponse
    {
        if ($user->password_set_at !== null) {
            return to_route('login');
        }

        return Inertia::render('auth/welcome', ['name' => Str::before($user->name, ' '), 'action' => URL::full()]);
    }

    public function setPassword(Request $request, User $user): RedirectResponse
    {
        abort_if($user->password_set_at !== null, 403);
        $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults()], 'accept_terms' => ['accepted']]);
        // Opening the link sent to the phone proves the number.
        $user->forceFill(['password' => $data['password'], 'password_set_at' => now(), 'mobile_verified_at' => $user->mobile_verified_at ?? now()])->save();
        app(RecordAuditEvent::class)->handle('user.password_set_from_link', $user);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/dashboard');
    }

    private function sendLink(User $user, Organisation $organisation): void
    {
        $link = URL::temporarySignedRoute('ecosystem.welcome', now()->addHours(self::LINK_HOURS), ['user' => $user->id]);
        $title = 'Welcome to Grassroots Enterprise, '.Str::before($user->name, ' ').'! '.$organisation->name.' started your account. Choose your own password (link valid 3 days).';
        $mobile = (string) $user->mobile;
        // The person is at the hub and asked for this, so it goes even after an earlier opt-out.
        GuardedMessaging::essential(fn () => $user->preferred_channel === 'sms'
            ? app(SmsGateway::class)->send($mobile, $title.' '.$link)
            : app(WhatsAppGateway::class)->sendTemplate($mobile, 'notification', ['title' => $title, 'link' => $link]));
    }

    private function hubStaff(Request $request, Organisation $organisation): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($organisation->type === OrganisationType::CommunityHub && ($organisation->isAdmin($user) || $user->can('staff')), 403);

        return $user;
    }
}
