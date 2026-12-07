<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\ProfileSteps;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Resumable profile wizard: every step saves on its own. */
class ProfileWizardController extends Controller
{
    public const SECTORS = [
        'agriculture', 'education', 'energy', 'finance', 'health', 'manufacturing', 'mining', 'retail',
        'technology', 'tourism', 'transport', 'water_sanitation', 'creative', 'other',
    ];

    public const LANGUAGES = [
        'English', 'isiZulu', 'isiXhosa', 'Afrikaans', 'Sepedi', 'Setswana', 'Sesotho', 'Xitsonga', 'siSwati',
        'Tshivenda', 'isiNdebele', 'South African Sign Language',
    ];

    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $profile = $this->profile($user);
        $done = $profile->completed_steps ?? [];

        $step = $request->query('step');
        if (! in_array($step, ProfileSteps::all(), true)) {
            $step = collect(ProfileSteps::all())->first(fn (string $s): bool => ! in_array($s, $done, true)) ?? ProfileSteps::BASICS;
        }

        return Inertia::render('identity/profile-wizard', [
            'step' => $step,
            'steps' => ProfileSteps::all(),
            'completedSteps' => $done,
            'profile' => $profile->only([
                'headline', 'bio', 'province', 'languages', 'interests', 'skills', 'expertise', 'sectors',
                'organisation_type', 'organisation_name',
            ]),
            'roleFields' => ProfileSteps::roleFields($user),
            'provinces' => Province::options(),
            'languages' => self::LANGUAGES,
            'sectors' => self::SECTORS,
        ]);
    }

    public function update(Request $request, string $step): RedirectResponse
    {
        abort_unless(in_array($step, ProfileSteps::all(), true), 404);

        $user = $this->user($request);
        $profile = $this->profile($user);

        $data = $step === ProfileSteps::BASICS
            ? $request->validate([
                'headline' => ['required', 'string', 'max:120'],
                'bio' => ['nullable', 'string', 'max:2000'],
                'province' => ['required', Rule::enum(Province::class)],
                'languages' => ['required', 'array', 'min:1'],
                'languages.*' => ['string', Rule::in(self::LANGUAGES)],
            ])
            : $request->validate($this->roleRules(ProfileSteps::roleFields($user)));

        $before = $profile->only(array_keys($data));
        $done = array_values(array_unique([...($profile->completed_steps ?? []), $step]));
        $complete = array_diff(ProfileSteps::all(), $done) === [];

        $profile->fill($data + [
            'completed_steps' => $done,
            'completed_at' => $complete ? ($profile->completed_at ?? now()) : null,
        ])->save();

        app(RecordAuditEvent::class)->handle('profile.updated', $profile, $before, $data);

        if ($complete) {
            return to_route('dashboard')->with('status', 'profile-complete');
        }

        $index = (int) array_search($step, ProfileSteps::all(), true);
        $next = ProfileSteps::all()[$index + 1] ?? ProfileSteps::BASICS;

        return to_route('identity.profile.show', ['step' => $next]);
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function roleRules(array $fields): array
    {
        $tags = ['nullable', 'array', 'max:10'];
        $all = [
            'interests' => $tags, 'interests.*' => ['string', 'max:40'],
            'skills' => $tags, 'skills.*' => ['string', 'max:40'],
            'expertise' => ['required', 'array', 'min:1', 'max:10'], 'expertise.*' => ['string', 'max:40'],
            'sectors' => ['required', 'array', 'min:1'], 'sectors.*' => [Rule::in(self::SECTORS)],
            'organisation_type' => ['required', Rule::in(['incubator', 'university', 'tvet', 'school', 'ngo', 'government', 'corporate', 'municipality', 'service_provider', 'other'])],
            'organisation_name' => ['required', 'string', 'max:255'],
        ];

        return array_filter($all, fn (string $key): bool => in_array(explode('.', $key)[0], $fields, true), ARRAY_FILTER_USE_KEY);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function profile(User $user): Profile
    {
        return Profile::firstOrCreate(['user_id' => $user->id]);
    }
}
