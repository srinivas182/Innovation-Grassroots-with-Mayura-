<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;

/** The single next-step card on the dashboard. */
final class NextStep
{
    /** @return array{title: string, description: string, href: string, action: string} */
    public static function for(User $user): array
    {
        if ($user->profile?->completed_at === null) {
            return [
                'title' => 'Complete your profile',
                'description' => 'Two short steps so mentors, teams and investors know who you are.',
                'href' => route('identity.profile.show', absolute: false),
                'action' => 'Continue profile',
            ];
        }

        if ($user->verified_at === null && Kyc::requiredFor($user)) {
            return [
                'title' => 'Verify your identity',
                'description' => 'Mentors, investors and organisations verify once with an ID document and a selfie. It usually takes a day.',
                'href' => route('identity.verification.show', absolute: false),
                'action' => 'Verify now',
            ];
        }

        return match ($user->active_role) {
            // S25 Part C A student without a mentor sees the mentors who match their idea first.
            Role::Student->value => $user->teams()->whereHas('mentorships', fn ($q) => $q->where('status', 'active'))->exists()
                ? ['title' => 'Start the Foundation track', 'description' => 'Short courses that help you get the most from your mentor.', 'href' => '/learn', 'action' => 'Go to Learning Academy']
                : ['title' => 'Find your mentor', 'description' => 'Vetted mentors who match your idea and the help you asked for. Apply in one click.', 'href' => '/mentors/for-you', 'action' => 'See mentors for you'],
            Role::Founder->value => ['title' => 'Register your venture', 'description' => 'Add your company, directors and documents in three steps.', 'href' => '/ventures/create', 'action' => 'Register venture'],
            Role::Mentor->value => ['title' => 'Apply to become a vetted mentor', 'description' => 'Tell us about your experience and add two references. Your vetting progress shows step by step.', 'href' => '/mentor/apply', 'action' => 'Apply or see progress'],
            Role::Investor->value => ['title' => 'Finish investor onboarding', 'description' => 'Tell us how you invest and what you look for. Data rooms open once you are verified.', 'href' => '/investor/onboarding', 'action' => 'Continue'],
            default => ['title' => 'Explore the Learning Academy', 'description' => 'Short South African courses on starting and growing a business.', 'href' => '/learn', 'action' => 'Open academy'],
        };
    }
}
