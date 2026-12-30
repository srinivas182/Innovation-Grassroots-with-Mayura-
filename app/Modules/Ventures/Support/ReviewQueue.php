<?php

namespace App\Modules\Ventures\Support;

use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;

/**
 * S58 Issues 30 Dec: one way into HQ's due diligence queue, for a registered venture and for a pitch. Opens a review
 * round with the checklist and tells HQ staff, so nothing sent for review is left without a reviewer.
 */
final class ReviewQueue
{
    public static function open(Venture $venture, User $by, ?Pitch $pitch, string $what): VentureReview
    {
        $review = VentureReview::create([
            'venture_id' => $venture->id, 'pitch_id' => $pitch?->id, 'round' => $venture->reviews()->count() + 1, 'submitted_by' => $by->id,
            'submitted_at' => now(), 'due_at' => now()->addDays(self::targetDays()),
        ]);
        foreach ((array) config('ventures.review.checklist') as $area => $group) {
            foreach ($group['items'] as $key => $label) {
                $review->items()->create(['area' => $area, 'item_key' => $area.'.'.$key, 'label' => $label]);
            }
        }
        app(RecordAuditEvent::class)->handle('review.submitted', $review, [], ['venture' => $venture->id, 'round' => $review->round, 'what' => $what]);
        foreach (User::role(['moderator', 'admin'])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Ventures, 'New '.$what.' to review: '.$venture->name, 'Round '.$review->round.', due by '.$review->due_at->format('j M Y').'.',
                '/admin/reviews/'.$review->id, 'Open');
        }

        return $review;
    }

    public static function targetDays(): int
    {
        return (int) config('ventures.review.target_days', 7);
    }
}
