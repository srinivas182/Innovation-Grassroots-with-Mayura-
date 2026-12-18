<?php

namespace App\Modules\Investing\Partners;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S22.3 What a manual partner reports from its own portal (money received, released or refunded). Staff verify it with
 * the existing escrow or Idea Bank action, which closes the report.
 *
 * @property int $id
 * @property int $investment_partner_id
 * @property int|null $user_id
 * @property string $subject_type escrow_payment or idea_offer
 * @property int $subject_id
 * @property string $kind received, released or refunded
 * @property string $reference
 * @property string|null $note
 * @property string $status open, accepted or rejected
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read InvestmentPartner $partner
 */
class PartnerReport extends Model
{
    public const KINDS = ['received' => 'Money received', 'released' => 'Money released', 'refunded' => 'Money refunded'];

    protected $fillable = ['investment_partner_id', 'user_id', 'subject_type', 'subject_id', 'kind', 'reference', 'note', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<InvestmentPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(InvestmentPartner::class, 'investment_partner_id');
    }

    /** Staff acted on the subject: open reports of that kind are accepted. */
    public static function close(string $subjectType, int $subjectId, string $kind, ?User $staff): void
    {
        self::where('subject_type', $subjectType)->where('subject_id', $subjectId)->where('kind', $kind)->where('status', 'open')
            ->update(['status' => 'accepted', 'decided_by' => $staff?->id, 'decided_at' => now()]);
    }

    /**
     * The latest open report per subject id, for the back-office lists.
     *
     * @return array<int, array{kind: string, reference: string, note: string|null, at: string}>
     */
    public static function openFor(string $subjectType): array
    {
        return self::where('subject_type', $subjectType)->where('status', 'open')->latest('id')->get()->unique('subject_id')
            ->mapWithKeys(fn (self $r): array => [$r->subject_id => [
                'kind' => self::KINDS[$r->kind] ?? $r->kind, 'reference' => $r->reference, 'note' => $r->note, 'at' => $r->created_at->diffForHumans(),
            ]])->all();
    }
}
