<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Support\MentorVetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Directory of vetted mentors who finished onboarding. */
class MentorDirectoryController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'sector' => ['nullable', Rule::in(ProfileWizardController::SECTORS)],
            'province' => ['nullable', Rule::enum(Province::class)],
            'language' => ['nullable', Rule::in(ProfileWizardController::LANGUAGES)],
        ]);

        $mentors = MentorVetting::listed()->with('user:id,name,verified_at')
            ->when($filters['sector'] ?? null, fn ($q, $s) => $q->whereJsonContains('sectors', $s))
            ->when($filters['province'] ?? null, fn ($q, $p) => $q->where('province', $p))
            ->when($filters['language'] ?? null, fn ($q, $l) => $q->whereJsonContains('languages', $l))
            ->orderBy('id')->limit(100)->get();

        return Inertia::render('mentorship/directory', [
            'mentors' => $mentors->map(fn (MentorProfile $m): array => [
                'id' => $m->id, 'name' => $m->user->name, 'headline' => $m->headline, 'bio' => $m->bio,
                'sectors' => $m->sectors ?? [], 'languages' => $m->languages ?? [], 'expertise' => $m->expertise ?? [],
                'province' => $m->province !== null ? Province::tryFrom($m->province)?->label() : null,
                'capacity' => $m->capacity, 'days' => array_keys($m->availability ?? []),
            ]),
            'filters' => ['sector' => $filters['sector'] ?? '', 'province' => $filters['province'] ?? '', 'language' => $filters['language'] ?? ''],
            'sectors' => ProfileWizardController::SECTORS, 'languages' => ProfileWizardController::LANGUAGES, 'provinces' => Province::options(),
        ]);
    }
}
