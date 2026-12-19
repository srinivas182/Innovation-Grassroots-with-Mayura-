<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Http\Controllers\ChapterController;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Identity\Actions\RegisterUser;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Identity\Support\SocialProviders;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class RegistrationController extends Controller
{
    /** S19.1 The sign-up choice that stands for the student and founder roles together. */
    public const INNOVATOR = 'innovator';

    public const INNOVATOR_TYPES = ['university' => 'University or college student', 'community' => 'Community innovator (I have an idea)'];

    public function create(Request $request): Response
    {
        /** @var array{provider: string, name: string, email: string}|null $social */
        $social = $request->session()->get(SocialAuthController::PENDING);

        // S19.1 Students and innovators are one choice (it gives both roles); the rest are listed as before.
        $roles = array_values(array_filter(Role::cases(), fn (Role $r): bool => $r->isSelfService() && ! in_array($r, [Role::Student, Role::Founder], true)));

        return Inertia::render('identity/register', [
            'roles' => [
                ['value' => self::INNOVATOR, 'label' => 'Student / Innovator', 'hint' => 'University students and anyone with an idea: learn, find a mentor, build a prototype and raise.'],
                ...array_map(fn (Role $r): array => ['value' => $r->value, 'label' => $r->label(), 'hint' => null], $roles),
            ],
            'innovatorTypes' => self::INNOVATOR_TYPES,
            // S20 Started with Google or Facebook: name and email are filled in.
            'social' => $social === null ? null : ['provider' => SocialProviders::ALL[$social['provider']] ?? $social['provider'],
                'name' => $social['name'], 'email' => $social['email']],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request, RegisterUser $register, SendOneTimeCode $sendCode): RedirectResponse
    {
        $request->merge(['mobile' => MobileNumber::normalise((string) $request->input('mobile')) ?? $request->input('mobile')]);

        $selfService = array_map(fn (Role $r): string => $r->value, array_filter(Role::cases(), fn (Role $r): bool => $r->isSelfService()));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'mobile' => ['required', 'string', 'regex:/^\+27[6-8]\d{8}$/', 'unique:'.User::class.',mobile'],
            'date_of_birth' => ['required', 'date', 'before:-10 years', 'after:-100 years'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in([...$selfService, self::INNOVATOR])],
            'innovator_type' => [Rule::requiredIf(fn (): bool => in_array(self::INNOVATOR, (array) $request->input('roles'), true)), 'nullable', Rule::in(array_keys(self::INNOVATOR_TYPES))],
            'institution' => ['required_if:innovator_type,university', 'nullable', 'string', 'max:160'],
            'study_year' => ['nullable', 'integer', 'between:1,8'],
            'preferred_channel' => ['nullable', Rule::in(['whatsapp', 'sms'])],
            'invitation_code' => ['nullable', 'string', 'max:40'],
            'accept_terms' => ['accepted'],
            // S24 POPIA permission is asked for on its own, not bundled with the terms.
            'accept_data' => ['accepted'],
        ], [
            'accept_data.accepted' => 'Tick the box to give us permission to hold your information. We cannot open an account without it.',
            'mobile.regex' => 'Enter a South African mobile number, for example 082 123 4567.',
            'date_of_birth.before' => 'You must be at least 10 years old to join.',
            'roles.required' => 'Choose at least one way you want to use the platform.',
            'innovator_type.required' => 'Tell us whether you are a university student or a community innovator.',
            'institution.required_if' => 'Which university or college?',
        ]);

        $innovator = [];
        if (in_array(self::INNOVATOR, $data['roles'], true)) {
            $data['roles'] = array_values(array_unique([Role::Student->value, Role::Founder->value, ...array_diff($data['roles'], [self::INNOVATOR])]));
            $innovator = ['innovator_type' => $data['innovator_type'], 'institution' => $data['innovator_type'] === 'university' ? $data['institution'] : null,
                'study_year' => $data['innovator_type'] === 'university' ? ($data['study_year'] ?? null) : null];
        }
        unset($data['innovator_type'], $data['institution'], $data['study_year']);

        /** @var array{name: string, email: string, mobile: string, date_of_birth: string, password: string, roles: list<string>, preferred_channel?: string, invitation_code?: string|null} $data */
        $user = $register->handle($data);
        if ($innovator !== []) {
            $user->profile?->update($innovator);
        }
        // S7-B1: a campus chapter referral link credits the ambassador and the chapter.
        ChapterController::credit($user, $request->cookie(ReferralCode::COOKIE), $request->ip());

        SocialAuthController::linkPending($request, $user);

        event(new Registered($user));
        Auth::login($user);

        $sendCode->handle($user, OneTimeCode::VERIFY_MOBILE);

        return to_route('identity.mobile.show');
    }
}
