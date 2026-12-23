<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Identity\Support\Industries;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Ventures\Enums\VentureStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** ME-04 Mentor profile and capacity. */
class MentorProfileController extends Controller
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public const SLOTS = ['morning', 'afternoon', 'evening'];

    public function edit(Request $request): Response
    {
        $user = $this->mentor($request);
        $profile = MentorProfile::firstOrNew(['user_id' => $user->id], ['capacity' => 2]);
        // QA 23 Dec: empty fields start from the sign-up and mentor-form answers.
        foreach (MentorVetting::suggestedProfile($user) as $field => $value) {
            if ($value !== null && in_array($profile->{$field}, [null, [], ''], true)) {
                $profile->{$field} = $value;
            }
        }

        return Inertia::render('mentorship/profile', [
            'profile' => [
                'headline' => $profile->headline ?? '', 'bio' => $profile->bio ?? '', 'capacity' => $profile->capacity,
                'availability' => $profile->availability ?? (object) [], 'languages' => $profile->languages ?? [],
                'sectors' => $profile->sectors ?? [], 'stages' => $profile->stages ?? [], 'expertise' => $profile->expertise ?? [], 'province' => $profile->province ?? '',
            ],
            'listed' => MentorVetting::listed()->where('user_id', $user->id)->exists(),
            'toBeShown' => MentorVetting::toBeShown($user),
            'days' => self::DAYS, 'slots' => self::SLOTS,
            'languages' => ProfileWizardController::LANGUAGES, 'sectors' => Industries::slugs(),
            'provinces' => Province::options(),
            'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->mentor($request);
        $data = $request->validate([
            'headline' => ['nullable', 'string', 'max:120'],
            'bio' => ['required', 'string', 'min:80', 'max:2000'],
            'capacity' => ['required', 'integer', 'min:1', 'max:10'],
            'availability' => ['required', 'array', 'min:1'],
            'availability.*' => ['array'],
            'availability.*.*' => [Rule::in(self::SLOTS)],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => [Rule::in(ProfileWizardController::LANGUAGES)],
            'sectors' => ['required', 'array', 'min:1'],
            'sectors.*' => [Rule::in(Industries::slugs())],
            'stages' => ['nullable', 'array'],
            'stages.*' => [Rule::enum(VentureStage::class)],
            'expertise' => ['nullable', 'array', 'max:10'],
            'expertise.*' => ['string', 'max:40'],
            'province' => ['nullable', Rule::enum(Province::class)],
        ], ['bio.min' => 'Write at least 80 characters so teams know how you can help.']);

        $unknownDays = array_diff(array_keys($data['availability']), self::DAYS);
        if ($unknownDays !== []) {
            return back()->withErrors(['availability' => 'Unknown day in availability.']);
        }
        $data['availability'] = array_filter($data['availability'], fn (array $slots): bool => $slots !== []);
        if ($data['availability'] === []) {
            return back()->withErrors(['availability' => 'Choose at least one time you are available.']);
        }

        $saved = MentorProfile::updateOrCreate(['user_id' => $user->id], $data);
        // QA 23 Dec: one profile for mentors. The account profile is filled from this one, so nobody is asked twice.
        MentorVetting::fillAccountProfile($user, $saved);
        MentorVetting::announceIfListed($user);
        app(RecordAuditEvent::class)->handle('mentor.profile_updated', $user, [], ['capacity' => $data['capacity']]);

        return back()->with('status', 'profile-saved');
    }

    /** QA 23 Dec: the prompt for "Draft with AI" on the mentor profile. Staff can edit it under AI prompts. */
    public const DRAFT_PROMPT = 'You write mentor profiles for Grassroots Enterprise, a South African platform where vetted mentors help young founders. '
        .'From the facts given, write in the first person, plain South African English, warm and specific, no hype and nothing invented. '
        .'Reply with JSON only: {"headline": "at most 80 characters", "bio": "120 to 600 characters: who you are, what you have done, how you help teams"}.';

    /**
     * QA 23 Dec: a headline and bio drafted from what the mentor told us at sign-up and on the mentor form. Nothing is
     * saved: the page fills the form and the mentor edits and saves. Without the live AI service, or if its reply cannot
     * be read, a plain draft is built from the same facts.
     */
    public function draft(Request $request, AiAssistant $ai): JsonResponse
    {
        $user = $this->mentor($request);
        $facts = MentorVetting::profileFacts($user);
        $fallback = MentorVetting::plainDraft($user);
        if (config('integrations.ai.driver') !== 'anthropic') {
            return response()->json($fallback + ['ai' => false]);
        }
        try {
            $output = $ai->draft('mentor_profile', AiPrompts::get('mentor_profile'), $facts, $user)->output;
            $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/s', '', (string) $output), true);
            if (is_array($json) && is_string($json['bio'] ?? null) && mb_strlen(trim($json['bio'])) >= 80) {
                return response()->json(['headline' => mb_substr(trim((string) ($json['headline'] ?? $fallback['headline'])), 0, 120), 'bio' => mb_substr(trim($json['bio']), 0, 2000), 'ai' => true]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json($fallback + ['ai' => false]);
    }

    private function mentor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole(Role::Mentor->value), 403);

        return $user;
    }
}
