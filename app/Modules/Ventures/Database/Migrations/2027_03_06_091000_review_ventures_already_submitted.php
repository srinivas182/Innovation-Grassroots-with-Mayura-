<?php

use App\Models\User;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Support\ReviewQueue;
use Illuminate\Database\Migrations\Migration;

/**
 * S59 Minutes of 30 Dec, point 10: ventures sent for review before S58 never reached HQ's queue. Open a review round
 * for each one that is "in review" without one, so HQ can check its documents and decide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Venture::where('status', VentureStatus::InReview)->whereDoesntHave('reviews', fn ($q) => $q->whereIn('status', VentureReview::ACTIVE))
            ->each(function (Venture $venture): void {
                $by = User::find($venture->created_by) ?? User::role('admin')->first();
                if ($by !== null) {
                    ReviewQueue::open($venture, $by, Pitch::where('venture_id', $venture->id)->first(), 'venture');
                }
            });
    }

    public function down(): void {}
};
