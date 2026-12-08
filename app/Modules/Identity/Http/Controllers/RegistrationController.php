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
    public function create(): Response
    {
        $roles = array_values(array_filter(Role::cases(), fn (Role $r): bool => $r->isSelfService()));

        return Inertia::render('identity/register', [
            'roles' => array_map(fn (Role $r): array => ['value' => $r->value, 'label' => $r->label()], $roles),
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
            'roles.*' => ['string', Rule::in($selfService)],
            'preferred_channel' => ['nullable', Rule::in(['whatsapp', 'sms'])],
            'invitation_code' => ['nullable', 'string', 'max:40'],
            'accept_terms' => ['accepted'],
        ], [
            'mobile.regex' => 'Enter a South African mobile number, for example 082 123 4567.',
            'date_of_birth.before' => 'You must be at least 10 years old to join.',
            'roles.required' => 'Choose at least one way you want to use the platform.',
        ]);

        /** @var array{name: string, email: string, mobile: string, date_of_birth: string, password: string, roles: list<string>, preferred_channel?: string, invitation_code?: string|null} $data */
        $user = $register->handle($data);
        // S7-B1: a campus chapter referral link credits the ambassador and the chapter.
        ChapterController::credit($user, $request->cookie(ReferralCode::COOKIE), $request->ip());

        event(new Registered($user));
        Auth::login($user);

        $sendCode->handle($user, OneTimeCode::VERIFY_MOBILE);

        return to_route('identity.mobile.show');
    }
}
