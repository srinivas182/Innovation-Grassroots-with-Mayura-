<?php

namespace App\Modules\Ventures\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who hears about a review: the founders (creator and team members) and the team's mentor. */
final class ReviewNotifications
{
    /** @return Collection<int, User> */
    public static function founders(Venture $venture): Collection
    {
        $ids = collect([$venture->created_by]);
        if ($venture->team_id !== null) {
            $ids = $ids->merge(DB::table('team_members')->where('team_id', $venture->team_id)->pluck('user_id'));
        }

        return User::whereIn('id', $ids->filter()->unique()->values())->get()->values()->toBase();
    }

    public static function mentorship(Venture $venture): ?Mentorship
    {
        return $venture->team_id === null ? null
            : Mentorship::with(['mentor', 'team:id,slug'])->where('team_id', $venture->team_id)->where('status', 'active')->first();
    }

    /** Tells the founders, and the team's mentor so they can help fix what the review found. */
    public static function notify(Venture $venture, string $title, ?string $body, string $mentorTitle, bool $urgent = false): void
    {
        $notifier = app(Notifier::class);
        foreach (self::founders($venture) as $founder) {
            $notifier->send($founder, Category::Ventures, $title, $body, '/ventures/'.$venture->slug.'/review', 'See review', urgent: $urgent);
        }
        $mentorship = self::mentorship($venture);
        if ($mentorship !== null) {
            $notifier->send($mentorship->mentor, Category::Ventures, $mentorTitle, $body, '/teams/'.$mentorship->team->slug.'/workspace', 'Open workspace', urgent: $urgent);
        }
    }
}
