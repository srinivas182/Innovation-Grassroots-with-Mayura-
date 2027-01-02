<?php

namespace App\Modules\Ventures\Growth;

use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\FundingApplication;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Models\SupplierDocument;
use App\Modules\Investing\Models\PitchIntroduction;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\IncubationApplication;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReferral;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Models\VentureTraction;

/**
 * S60 Minutes of 30 Dec, point 9: the five stages after registration. Pitching comes first; once HQ approves the venture,
 * market access, incubation, commercialisation and referral support all open together, because a real business works on
 * several at once. Each stage ticks itself off from what the venture has already done.
 */
final class VentureGrowth
{
    public const STAGES = [
        'pitching' => 'Pitching', 'market' => 'Market access', 'incubation' => 'Incubation', 'commercialisation' => 'Commercialisation', 'referrals' => 'Referral support',
    ];

    public static function approved(Venture $venture): bool
    {
        // S68 Mohit 2 Jan: Grow opens once HQ approves, also while the listing package is still to be paid.
        return $venture->status === VentureStatus::Live || $venture->awaitingListingFee();
    }

    /** Company documents all checked by HQ: needed before funding applications. */
    public static function documentsVerified(Venture $venture): bool
    {
        $docs = $venture->documents()->whereNotNull('folder_id');

        return (clone $docs)->exists() && ! (clone $docs)->where(fn ($q) => $q->whereNull('review_status')->orWhere('review_status', '!=', 'verified'))->exists();
    }

    /**
     * @return array<string, array{key: string, title: string, status: string, done: list<array{label: string, done: bool}>}>
     */
    public static function stages(Venture $venture): array
    {
        $open = self::approved($venture);
        $pitch = Pitch::where('venture_id', $venture->id)->first();
        $review = VentureReview::where('venture_id', $venture->id)->latest('id')->first();
        $intros = PitchIntroduction::where('venture_id', $venture->id)->count();
        $pilots = Pilot::where('venture_id', $venture->id)->count();
        $challenges = $venture->team_id === null ? 0 : ChallengeSubmission::where('team_id', $venture->team_id)->count();
        $supplier = SupplierDocument::where('venture_id', $venture->id)->count();
        $applications = IncubationApplication::where('venture_id', $venture->id)->pluck('status');
        $months = VentureTraction::where('venture_id', $venture->id)->where('revenue', '>', 0)->count();
        $funding = FundingApplication::where('venture_id', $venture->id)->count();
        $referrals = VentureReferral::where('venture_id', $venture->id)->pluck('status');

        $stage = function (string $key, array $done, bool $complete) use ($open): array {
            $started = collect($done)->contains('done', true);
            $status = $key !== 'pitching' && ! $open ? 'locked' : ($complete ? 'done' : ($started ? 'in_progress' : 'to_do'));

            return ['key' => $key, 'title' => self::STAGES[$key], 'status' => $status, 'done' => $done];
        };

        return [
            'pitching' => $stage('pitching', [
                ['label' => 'Pitch written', 'done' => $review !== null || ($pitch !== null && filled($pitch->problem))],
                ['label' => 'Checked by your mentor', 'done' => $pitch?->mentor_approved_at !== null],
                ['label' => 'Sent to HQ for due diligence', 'done' => $review !== null],
                ['label' => 'Approved by HQ', 'done' => $open],
                ['label' => $venture->awaitingListingFee() ? 'Listing package paid, then shown to matched investors' : 'Shown to matched investors', 'done' => $venture->status === VentureStatus::Live],
            ], $open),
            'market' => $stage('market', [
                ['label' => 'Introduced to investors ('.$intros.')', 'done' => $intros > 0],
                ['label' => 'Applied to corporate challenges or pilots ('.($pilots + $challenges).')', 'done' => $pilots + $challenges > 0],
                ['label' => 'Supplier pack ready for corporate buyers', 'done' => $supplier > 0],
            ], Pilot::where('venture_id', $venture->id)->whereIn('status', ['running', 'completed'])->exists()),
            'incubation' => $stage('incubation', [
                ['label' => 'Applied to an incubator ('.$applications->count().')', 'done' => $applications->isNotEmpty()],
                ['label' => 'Accepted into an incubation programme', 'done' => $applications->contains('accepted')],
            ], $applications->contains('accepted')),
            'commercialisation' => $stage('commercialisation', [
                ['label' => 'Monthly sales reported ('.$months.' month'.($months === 1 ? '' : 's').')', 'done' => $months > 0],
                ['label' => 'Three months of sales', 'done' => $months >= 3],
                ['label' => 'Applied for funding ('.$funding.')', 'done' => $funding > 0],
            ], $months >= 3),
            'referrals' => $stage('referrals', [
                ['label' => 'Asked HQ for a referral ('.$referrals->count().')', 'done' => $referrals->isNotEmpty()],
                ['label' => 'Referred to a partner', 'done' => $referrals->contains(fn (string $s): bool => in_array($s, ['referred', 'helped'], true))],
                ['label' => 'A partner helped', 'done' => $referrals->contains('helped')],
            ], $referrals->contains('helped')),
        ];
    }
}
