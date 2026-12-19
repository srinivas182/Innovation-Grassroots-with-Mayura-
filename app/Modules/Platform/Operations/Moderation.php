<?php

namespace App\Modules\Platform\Operations;

use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\ProviderReview;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Mentorship\Models\CofounderProfile;
use App\Modules\Mentorship\Models\MentorOutcome;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * S7-A1 What people can report, how staff see it, who owns it and what "remove" does.
 * Removing is gentle where it can be: posts and profiles are hidden, not deleted.
 */
final class Moderation
{
    /** @var array<string, array{label: string, model: class-string<Model>}> */
    public const TYPES = [
        'provider_review' => ['label' => 'Provider review', 'model' => ProviderReview::class],
        'investor_question' => ['label' => 'Investor question', 'model' => InvestorQuestion::class],
        'job' => ['label' => 'Job post', 'model' => VentureJob::class],
        'event' => ['label' => 'Event', 'model' => Event::class],
        'cofounder_profile' => ['label' => 'Co-founder profile', 'model' => CofounderProfile::class],
        'mentor_outcome' => ['label' => 'Mentor result', 'model' => MentorOutcome::class],
    ];

    public static function find(string $type, int $id): ?Model
    {
        $class = self::TYPES[$type]['model'] ?? null;

        return $class === null ? null : $class::query()->find($id);
    }

    /** A short text staff read in the queue. */
    public static function summary(string $type, ?Model $content): string
    {
        if ($content === null) {
            return 'Already removed';
        }

        return Str::limit((string) match ($type) {
            'provider_review' => $content->getAttribute('body') ?? ($content->getAttribute('rating').' stars'),
            'investor_question' => $content->getAttribute('body'),
            'job' => $content->getAttribute('title').': '.$content->getAttribute('description'),
            'event' => $content->getAttribute('title').': '.$content->getAttribute('description'),
            'cofounder_profile' => $content->getAttribute('pitch'),
            'mentor_outcome' => $content->getAttribute('title'),
            default => '',
        }, 300);
    }

    /** QA GE-013 Where staff open the reported content itself, when it has its own page. */
    public static function url(string $type, ?Model $content): ?string
    {
        if ($content === null) {
            return null;
        }

        return match ($type) {
            'job' => '/jobs/'.$content->getAttribute('slug'),
            'event' => '/events/'.$content->getAttribute('slug'),
            default => null,
        };
    }

    /** @return list<User> the people told when their content is removed */
    public static function owners(string $type, Model $content): array
    {
        $id = match ($type) {
            'provider_review', 'investor_question', 'cofounder_profile' => $content->getAttribute('user_id'),
            'mentor_outcome' => $content->getAttribute('mentor_id') ?? $content->getAttribute('user_id'),
            'event' => $content->getAttribute('created_by'),
            default => null,
        };
        if ($content instanceof VentureJob) {
            return ReviewNotifications::founders($content->venture)->values()->all();
        }
        $user = $id === null ? null : User::find((int) $id);

        return $user === null ? [] : [$user];
    }

    public static function remove(string $type, Model $content): void
    {
        match ($type) {
            'job' => $content->update(['status' => 'closed']),
            'event' => $content->update(['published_at' => null]),
            'cofounder_profile' => $content->update(['active' => false]),
            default => $content->delete(),
        };
    }
}
