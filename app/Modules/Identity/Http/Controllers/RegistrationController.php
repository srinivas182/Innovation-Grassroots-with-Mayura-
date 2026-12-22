<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Http\Controllers\ChapterController;
use App\Modules\Ecosystem\Models\Campus;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\OrganisationJoinRequest;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Support\CampusAmbassadors;
use App\Modules\Ecosystem\Support\OrganisationJoins;
use App\Modules\Identity\Actions\RegisterUser;
use App\Modules\Identity\Actions\SendEmailCode;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\Assistance;
use App\Modules\Identity\Support\Demographics;
use App\Modules\Identity\Support\Industries;
use App\Modules\Identity\Support\Locations;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Identity\Support\ProfileSteps;
use App\Modules\Identity\Support\SocialProviders;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Mentorship\Support\MentorMatches;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegistrationController extends Controller
{
    /** S19.1 The sign-up choice that stands for the student and founder roles together. */
    public const INNOVATOR = 'innovator';

    /** S27 A sponsor signs up as the admin of a sponsor organisation. */
    public const SPONSOR = 'sponsor';

    public const INNOVATOR_TYPES = ['university' => 'University or college student', 'community' => 'Community innovator (I have an idea)'];

    public function create(Request $request): Response
    {
        /** @var array{provider: string, name: string, email: string}|null $social */
        $social = $request->session()->get(SocialAuthController::PENDING);

        // S19.1 Students and innovators are one choice (it gives both roles); the rest are listed as before.
        $roles = array_values(array_filter(Role::cases(), fn (Role $r): bool => $r->isSelfService() && ! in_array($r, [Role::Student, Role::Founder], true)));

        return Inertia::render('identity/register', [
            // S25 Part B Everything the role and "about you" steps choose from.
            'industries' => Industries::slugs(),
            'assistance' => Assistance::OPTIONS,
            'genders' => Demographics::GENDER,
            'provinces' => Province::options(),
            'municipalities' => Locations::byProvince(),
            'countries' => Locations::countryOptions(),
            'organisations' => ['mentor' => OrganisationJoins::options(OrganisationJoinRequest::MENTOR), 'student' => OrganisationJoins::options(OrganisationJoinRequest::STUDENT)],
            'roles' => [
                ['value' => self::INNOVATOR, 'label' => 'Student / Innovator', 'hint' => 'University students and anyone with an idea: learn, find a mentor, build a prototype and raise.'],
                ...array_map(fn (Role $r): array => ['value' => $r->value, 'label' => $r->label(), 'hint' => null], $roles),
                // S27 Sponsors register their organisation; they become its admin once HQ verifies them.
                ['value' => self::SPONSOR, 'label' => 'Sponsor / funder', 'hint' => null],
            ],
            'campuses' => CampusAmbassadors::options(),
            'sponsorTypes' => CampusAmbassadors::SPONSOR_TYPES,
            'innovatorTypes' => self::INNOVATOR_TYPES,
            // S20 Started with Google or Facebook: name and email are filled in.
            'social' => $social === null ? null : ['provider' => SocialProviders::ALL[$social['provider']] ?? $social['provider'],
                'name' => $social['name'], 'email' => $social['email']],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request, RegisterUser $register, SendOneTimeCode $sendCode): RedirectResponse
    {
        $role = (string) collect((array) $request->input('roles'))->first();
        // S25 Part B, narrowed in S28: only investors may live outside South Africa; everyone else gives a South African address.
        $abroadAllowed = $role === Role::Investor->value;
        $country = $abroadAllowed ? strtoupper((string) $request->input('country', 'ZA')) : 'ZA';
        $local = $country === 'ZA';
        // S28 A form keeps answers from a role the person looked at first (a student's university, a campus); only the
        // chosen role's answers count, so a hidden answer can never block sign-up.
        $notFor = array_merge(
            $role === self::INNOVATOR ? [] : ['innovator_type', 'institution', 'study_year', 'idea_summary'],
            in_array($role, [self::INNOVATOR, Role::CampusAmbassador->value], true) ? [] : ['campus_id'],
            $role === self::SPONSOR ? [] : ['sponsor_type'],
        );
        foreach ($notFor as $field) {
            $request->request->remove($field);
        }
        $request->merge([
            'country' => $country,
            'mobile' => $local ? (MobileNumber::normalise((string) $request->input('mobile')) ?? $request->input('mobile'))
                : '+'.preg_replace('/\D+/', '', (string) $request->input('mobile')),
        ]);

        $selfService = array_map(fn (Role $r): string => $r->value, array_filter(Role::cases(), fn (Role $r): bool => $r->isSelfService()));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'mobile' => ['required', 'string', $local ? 'regex:/^\+27[6-8]\d{8}$/' : 'regex:/^\+[1-9]\d{7,14}$/', 'unique:'.User::class.',mobile'],
            'date_of_birth' => ['required', 'date', 'before:-10 years', 'after:-100 years'],
            'password' => ['required', 'confirmed', Password::defaults()],
            // S25 Part B One main role at sign-up; more can be added later in Settings.
            'roles' => ['required', 'array', 'size:1'],
            'roles.*' => ['string', Rule::in([...$selfService, self::INNOVATOR, self::SPONSOR])],
            // S27 A campus ambassador claims one free campus; a sponsor says what kind of organisation it is.
            'campus_id' => [Rule::requiredIf(fn (): bool => $role === Role::CampusAmbassador->value), 'nullable', 'integer', 'exists:campuses,id'],
            'sponsor_type' => [Rule::requiredIf(fn (): bool => $role === self::SPONSOR), 'nullable', Rule::in(array_keys(CampusAmbassadors::SPONSOR_TYPES))],
            'innovator_type' => [Rule::requiredIf(fn (): bool => in_array(self::INNOVATOR, (array) $request->input('roles'), true)), 'nullable', Rule::in(array_keys(self::INNOVATOR_TYPES))],
            // S27 Students choose their campus from the list; "not on the list" lets them type it.
            'institution' => [Rule::requiredIf(fn (): bool => $request->input('innovator_type') === 'university' && ! $request->filled('campus_id')), 'nullable', 'string', 'max:160'],
            'study_year' => ['nullable', 'integer', 'between:1,8'],
            'preferred_channel' => ['nullable', Rule::in(['whatsapp', 'sms'])],
            'invitation_code' => ['nullable', 'string', 'max:40'],
            'accept_terms' => ['accepted'],
            // S24 POPIA permission is asked for on its own, not bundled with the terms.
            'accept_data' => ['accepted'],
            // S25 Part B The role step.
            'industries' => [Rule::requiredIf(fn (): bool => in_array($role, [self::INNOVATOR, Role::Mentor->value, Role::Investor->value, Role::IdeaBuyer->value], true)), 'nullable', 'array', 'max:10'],
            'industries.*' => ['string', Rule::in(Industries::slugs())],
            'assistance' => [Rule::requiredIf(fn (): bool => in_array($role, [self::INNOVATOR, Role::Mentor->value], true)), 'nullable', 'array', 'max:13'],
            'assistance.*' => ['string', Rule::in(array_keys(Assistance::OPTIONS))],
            'idea_summary' => [Rule::requiredIf(fn (): bool => $role === self::INNOVATOR), 'nullable', 'string', 'min:30', 'max:280'],
            'organisation_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($role): void {
                $kind = $role === Role::Mentor->value ? OrganisationJoinRequest::MENTOR : ($role === self::INNOVATOR ? OrganisationJoinRequest::STUDENT : null);
                if ($kind === null || ! OrganisationJoins::allowed((int) $value, $kind)) {
                    $fail('Choose an organisation from the list.');
                }
            }],
            'organisation_name' => [Rule::requiredIf(fn (): bool => in_array($role, [Role::OrganisationAdmin->value, Role::CorporateAdmin->value, Role::ServiceProvider->value, self::SPONSOR], true)), 'nullable', 'string', 'max:160'],
            // S25 Part B About you.
            'gender' => ['required', Rule::in(array_keys(Demographics::GENDER))],
            'country' => ['required', Rule::in(array_keys(Locations::COUNTRIES))],
            'province' => [Rule::requiredIf($local), 'nullable', Rule::enum(Province::class)],
            'municipality_code' => [Rule::requiredIf($local), 'nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if (! Locations::inProvince((string) $value, (string) $request->input('province'))) {
                    $fail('Choose your municipality from the list for your province.');
                }
            }],
            'region' => [Rule::requiredIf(! $local), 'nullable', 'string', 'max:80'],
            'city' => [Rule::requiredIf(! $local), 'nullable', 'string', 'max:80'],
            'suburb' => [Rule::requiredIf($local), 'nullable', 'string', 'max:80'],
            'street' => ['required', 'string', 'max:160'],
            'postal_code' => ['required', 'string', $local ? 'regex:/^\d{4}$/' : 'regex:/^[A-Za-z0-9 -]{2,12}$/'],
        ], [
            'industries.required' => 'Choose at least one industry.',
            'assistance.required' => $role === Role::Mentor->value ? 'Choose at least one way you can help.' : 'Choose at least one kind of help you want.',
            'idea_summary.required' => 'Describe your idea in a sentence or two.',
            'organisation_name.required' => 'Enter the name of your organisation.',
            'gender.required' => 'Choose an answer, or "Prefer not to say".',
            'province.required' => 'Choose your province.',
            'municipality_code.required' => 'Choose your municipality.',
            'suburb.required' => 'Enter your suburb, township or town.',
            'street.required' => 'Enter your street address.',
            'postal_code.required' => 'Enter your postal code.',
            'postal_code.regex' => $local ? 'A South African postal code has 4 digits.' : 'Check the postal code.',
            'mobile.regex' => $local ? 'Enter a South African mobile number, for example 082 123 4567.' : 'Enter your mobile number with the country code, for example +44 7700 900123.',
            'roles.size' => 'Choose one role. You can add more later in Settings.',
            'campus_id.required' => 'Choose your campus.',
            'sponsor_type.required' => 'Choose what kind of organisation you are.',
            'accept_data.accepted' => 'Tick the box to give us permission to hold your information. We cannot open an account without it.',
            'date_of_birth.before' => 'You must be at least 10 years old to join.',
            'roles.required' => 'Choose at least one way you want to use the platform.',
            'innovator_type.required' => 'Tell us whether you are a university student or a community innovator.',
            'institution.required_if' => 'Which university or college?',
        ]);

        $innovator = [];
        if (in_array(self::INNOVATOR, $data['roles'], true)) {
            $data['roles'] = array_values(array_unique([Role::Student->value, Role::Founder->value, ...array_diff($data['roles'], [self::INNOVATOR])]));
            $innovator = ['innovator_type' => $data['innovator_type'], 'institution' => $data['innovator_type'] === 'university' ? ($data['institution'] ?? null) : null,
                'study_year' => $data['innovator_type'] === 'university' ? ($data['study_year'] ?? null) : null];
        }
        unset($data['innovator_type'], $data['institution'], $data['study_year']);
        // S27 Sponsors are organisation admins underneath; the profile remembers they joined as a sponsor.
        $sponsor = $role === self::SPONSOR ? ['joined_as' => self::SPONSOR, 'organisation_type' => $data['sponsor_type']] : [];
        if ($sponsor !== []) {
            $data['roles'] = [Role::OrganisationAdmin->value];
        }
        $campusId = isset($data['campus_id']) ? (int) $data['campus_id'] : null;
        $studentCampus = null;
        if ($campusId !== null && $role !== Role::CampusAmbassador->value) {
            // A student's campus: where they study (any number of students a campus).
            $studentCampus = $role === self::INNOVATOR && ($innovator['innovator_type'] ?? null) === 'university' ? Campus::find($campusId) : null;
            $campusId = null;
        }
        if ($studentCampus !== null) {
            $innovator['institution'] = $studentCampus->label();
            $innovator['campus_id'] = $studentCampus->id;
        }
        if ($campusId !== null && Campus::whereKey($campusId)->whereNotNull('ambassador_id')->exists()) {
            throw ValidationException::withMessages(['campus_id' => 'That campus already has an ambassador. Choose another campus.']);
        }
        unset($data['campus_id'], $data['sponsor_type']);

        // S25 Part B Role answers and "about you" go on the profile; the organisation link waits for the organisation.
        $details = [
            'sectors' => $data['industries'] ?? null, 'assistance' => $data['assistance'] ?? null, 'idea_summary' => $data['idea_summary'] ?? null,
            'organisation_name' => $data['organisation_name'] ?? null, 'gender' => $data['gender'], 'country' => $data['country'],
            'province' => $local ? $data['province'] : null, 'municipality_code' => $local ? $data['municipality_code'] : null,
            'region' => $local ? null : $data['region'], 'city' => $local ? Locations::municipality($data['municipality_code'] ?? null) : $data['city'],
            'suburb' => $data['suburb'] ?? null, 'street' => $data['street'], 'postal_code' => strtoupper(trim($data['postal_code'])),
        ];
        $joinOrganisation = isset($data['organisation_id']) ? Organisation::find($data['organisation_id']) : null;
        foreach (['industries', 'assistance', 'idea_summary', 'organisation_id', 'organisation_name', 'gender', 'country', 'province', 'municipality_code',
            'region', 'city', 'suburb', 'street', 'postal_code'] as $key) {
            unset($data[$key]);
        }

        /** @var array{name: string, email: string, mobile: string, date_of_birth: string, password: string, roles: list<string>, preferred_channel?: string, invitation_code?: string|null} $data */
        $user = $register->handle($data);
        $user->profile?->update($innovator + $details + $sponsor);
        if ($campusId !== null) {
            CampusAmbassadors::claim($user, $campusId);
        }
        // S26 Part B Every role except students and innovators starts the Verified member check.
        TrustCheck::start($user);
        // S25 Part C One student, one idea: their idea gets its own team, so mentors can be matched straight away.
        if ($role === self::INNOVATOR && $user->profile !== null) {
            MentorMatches::soloTeam($user, $user->profile);
        }
        $user->profile !== null && ProfileSteps::markAnsweredAtSignUp($user, $user->profile);
        if ($joinOrganisation !== null) {
            OrganisationJoins::request($user, $joinOrganisation, $role === Role::Mentor->value ? OrganisationJoinRequest::MENTOR : OrganisationJoinRequest::STUDENT);
        }
        // S7-B1: a campus chapter referral link credits the ambassador and the chapter.
        ChapterController::credit($user, $request->cookie(ReferralCode::COOKIE), $request->ip());

        SocialAuthController::linkPending($request, $user);

        event(new Registered($user));
        Auth::login($user);

        $sendCode->handle($user, OneTimeCode::VERIFY_MOBILE);
        // S26 Part A The email code goes out at the same time (Google and Facebook sign-ups have a confirmed email already).
        if ($user->email_verified_at === null) {
            app(SendEmailCode::class)->handle($user);
        }

        return to_route('identity.mobile.show');
    }
}
