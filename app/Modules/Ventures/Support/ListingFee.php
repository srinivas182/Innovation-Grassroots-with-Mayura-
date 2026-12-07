<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Enums\VentureKind;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;

/**
 * S6-C2 The listing package is paid before a checked venture goes live. Team projects
 * (students) are free, administrators can waive the fee, and a fee of R0 or a switched-off
 * plan means no fee.
 */
final class ListingFee
{
    public const PLAN = 'listing_package';

    public static function required(Venture $venture): bool
    {
        if ($venture->kind === VentureKind::TeamProject || $venture->listing_fee_paid_at !== null || $venture->listing_fee_waived_at !== null) {
            return false;
        }
        $plan = Plan::where('key', self::PLAN)->first();

        return $plan !== null && $plan->active && $plan->price_cents > 0;
    }

    public static function checkoutUrl(Venture $venture): string
    {
        return '/billing/checkout/'.self::PLAN.'?venture='.$venture->slug;
    }

    /** Called when the package is paid. */
    public static function paid(Venture $venture): void
    {
        $venture->update(['listing_fee_paid_at' => now()]);
        self::publishIfWaiting($venture);
    }

    public static function waive(Venture $venture): void
    {
        $venture->update(['listing_fee_waived_at' => now()]);
        app(RecordAuditEvent::class)->handle('venture.listing_fee_waived', $venture);
        self::publishIfWaiting($venture);
    }

    /** A venture that passed due diligence and was waiting only for the fee goes live. */
    public static function publishIfWaiting(Venture $venture): void
    {
        $pitch = Pitch::where('venture_id', $venture->id)->first();
        if ($pitch === null || $pitch->status !== 'awaiting_fee') {
            return;
        }
        $venture->update(['status' => VentureStatus::Live, 'listed_at' => now()]);
        $pitch->update(['status' => 'listed']);
        foreach (ReviewNotifications::founders($venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Ventures, $venture->name.' is live for investors', 'Investors can now see your pitch.', '/ventures/'.$venture->slug.'/investors', 'See investor interest');
        }
    }
}
