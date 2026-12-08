<?php

namespace App\Modules\Investing\Support;

use App\Models\User;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Models\ClubPledge;
use App\Modules\Investing\Models\ClubProposal;
use App\Modules\Investing\Models\ClubVote;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Protection\InvestorProtection;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * S14 Syndicates: who may lead, opening, backing through escrow, closing and cancelling. A backing is
 * a commitment carrying the syndicate, so escrow, FICA and the success fee apply exactly as for a
 * direct commitment; the nominee partner holds the shares for all backers.
 */
class Syndicates
{
    public const ACTIVE_BACKING = ['awaiting_signature', 'signed', 'countersigned'];

    /** Syndicates run only while commitments, escrow and a nominee partner are all active. */
    public static function available(): bool
    {
        return DealSettings::commitmentsEnabled() && Partners::escrowActive() && Partners::active('nominee') !== null;
    }

    /** Why this person cannot lead a syndicate, or null when they can (decision 2). */
    public static function cannotLead(User $user): ?string
    {
        return match (true) {
            ! InvestorAccess::isVerified($user) => 'Only verified investors can lead a syndicate.',
            AngelAcademy::certificate($user) === null => 'Complete the Angel Investor Academy to lead a syndicate.',
            ! self::hasVerifiedInvestment($user) => 'Lead a syndicate after your first verified investment.',
            default => null,
        };
    }

    public static function hasVerifiedInvestment(User $user): bool
    {
        return Commitment::where('user_id', $user->id)->where('status', 'closed')
            ->whereIn('round_id', FundingRound::verified()->select('id'))->exists();
    }

    /**
     * @param  array{name: string, venture_id: int, target: int, minimum_ticket: int, carry_percent: float|int|string, closes_at: string, terms?: string|null, club_proposal_id?: int|null, lead_amount?: int, conflicts?: string}  $data
     */
    public static function open(User $lead, array $data): Syndicate
    {
        $nominee = Partners::active('nominee') ?? throw new \RuntimeException('No nominee partner is active.');
        $slug = Str::slug($data['name']);
        $base = $slug;
        for ($i = 2; Syndicate::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }
        $syndicate = Syndicate::create([
            ...$data, 'slug' => $slug, 'lead_id' => $lead->id, 'status' => 'open', 'opened_at' => now(), 'nominee_partner_id' => $nominee->id,
        ]);
        app(RecordAuditEvent::class)->handle('syndicate.opened', $syndicate, [], ['target' => $syndicate->target, 'carry' => $syndicate->carry_percent, 'lead_amount' => $syndicate->lead_amount]);
        // S15.5 Investors who follow this lead hear about it first.
        $followers = User::whereIn('id', DB::table('lead_follows')->where('lead_id', $lead->id)->pluck('user_id'))->get();
        foreach ($followers as $follower) {
            app(Notifier::class)->send($follower, Category::Funding, $lead->name.' opened a syndicate: '.$syndicate->name,
                'Into '.$syndicate->venture->name.'. Smallest backing R'.number_format($syndicate->minimum_ticket, 0, '.', ' ').', carry '.$syndicate->carry().'.',
                '/syndicates/'.$syndicate->slug, 'Open syndicate');
        }

        return $syndicate;
    }

    /**
     * Amounts committed (active backings) and in escrow, for progress.
     *
     * @return array{committed: int, inEscrow: int, backers: int}
     */
    public static function progress(Syndicate $syndicate): array
    {
        $active = $syndicate->backings()->whereIn('status', [...self::ACTIVE_BACKING, 'closed'])->get();

        return [
            'committed' => (int) $active->sum('amount'),
            'inEscrow' => (int) EscrowPayment::whereIn('commitment_id', $active->pluck('id'))->whereIn('status', ['funds_received', 'release_due', 'partly_released', 'released'])->sum('amount'),
            'backers' => $active->count(),
        ];
    }

    /** Why this person cannot back the syndicate with this amount, or null when they can. */
    public static function cannotBack(Syndicate $syndicate, User $user, int $amount): ?string
    {
        $progress = self::progress($syndicate);

        return match (true) {
            ! self::available() || $syndicate->status !== 'open' || ($syndicate->closes_at?->isPast() ?? false) => 'This syndicate is not open to backers.',
            ! InvestorAccess::isVerified($user) => 'Only verified investors can back a syndicate.',
            ($blocked = Milestones::blocksCommitments($syndicate->venture)) !== null => $blocked,
            ($check = InvestorProtection::blocks($user)) !== null => $check,
            ! FicaCheck::current($user) => 'Complete FICA for investing first.',
            Commitment::where('venture_id', $syndicate->venture_id)->where('user_id', $user->id)->whereIn('status', self::ACTIVE_BACKING)->exists() => 'You already have a commitment to this venture. Withdraw it first to change it.',
            $amount < $syndicate->minimum_ticket => 'The smallest backing is R'.number_format($syndicate->minimum_ticket, 0, '.', ' ').'.',
            $syndicate->target < $progress['committed'] + $amount => 'Only R'.number_format(max(0, $syndicate->target - $progress['committed']), 0, '.', ' ').' is left to reach the target.',
            default => null,
        };
    }

    /** The backer's commitment and the agreement they sign with a one-time code; signing opens escrow. */
    public static function back(Syndicate $syndicate, User $user, int $amount): LegalDocument
    {
        return DB::transaction(function () use ($syndicate, $user, $amount): LegalDocument {
            $venture = $syndicate->venture;
            $commitment = Commitment::create(['venture_id' => $venture->id, 'user_id' => $user->id, 'amount' => $amount, 'syndicate_id' => $syndicate->id]);
            $document = app(LegalSigning::class)->make('syndicate_agreement', [
                '{{syndicate.name}}' => $syndicate->name, '{{lead.name}}' => $syndicate->lead->name,
                '{{venture.name}}' => $venture->name, '{{venture.legal_name}}' => $venture->legal_name ?? $venture->name,
                '{{investor.name}}' => $user->name, '{{investor.email}}' => $user->email, '{{amount}}' => 'R'.number_format($amount, 0, '.', ' '),
                '{{carry}}' => $syndicate->carry(), '{{escrow.partner}}' => Partners::active('escrow')->name ?? 'the escrow partner',
                '{{nominee.partner}}' => $syndicate->nominee->name ?? 'the nominee partner',
            ], [['user_id' => $user->id, 'role' => 'backer']], $commitment, $venture->id);
            $commitment->update(['legal_document_id' => $document->id]);
            app(RecordAuditEvent::class)->handle('syndicate.backed', $syndicate, [], ['amount' => $amount]);
            app(Notifier::class)->send($syndicate->lead, Category::Funding, 'New backer for '.$syndicate->name, $user->name.' is backing R'.number_format($amount, 0, '.', ' ').' once they sign.', '/syndicates/'.$syndicate->slug, 'Open syndicate');

            return $document;
        });
    }

    /**
     * S14.2 Invites the club members who voted yes, each with their pledge as the suggested amount.
     * Members who voted no or abstained are not asked, and nobody is committed automatically.
     */
    public static function inviteClub(Syndicate $syndicate): int
    {
        $proposal = ClubProposal::with('club')->findOrFail($syndicate->club_proposal_id);
        $yes = ClubVote::where('investment_club_proposal_id', $proposal->id)->where('vote', 'yes')->pluck('user_id');
        $members = $proposal->club->members()->whereIn('users.id', $yes)->where('users.id', '!=', $syndicate->lead_id)->get();
        foreach ($members as $member) {
            $pledge = (int) ClubPledge::where('investment_club_id', $proposal->investment_club_id)->where('user_id', $member->id)->value('amount');
            $suggested = max($syndicate->minimum_ticket, $pledge);
            app(Notifier::class)->send($member, Category::Funding, $proposal->club->name.': back the '.$syndicate->venture->name.' syndicate',
                'The club\'s vote passed and '.$syndicate->lead->name.' opened a syndicate. Your pledge was R'.number_format($pledge, 0, '.', ' ').'. Nothing is taken until you sign and pay.',
                '/syndicates/'.$syndicate->slug.'?amount='.$suggested, 'Review and back');
        }

        return $members->count();
    }

    /** S15.5 The lead's own active backing: at least the smallest backing, like any backer. */
    public static function leadStake(Syndicate $syndicate): int
    {
        return (int) $syndicate->backings()->where('user_id', $syndicate->lead_id)->whereIn('status', [...self::ACTIVE_BACKING, 'closed'])->sum('amount');
    }

    public static function close(Syndicate $syndicate): void
    {
        abort_unless($syndicate->status === 'open', 422, 'This syndicate is not open.');
        abort_if(self::leadStake($syndicate) < $syndicate->minimum_ticket, 422,
            'Back your own syndicate with at least R'.number_format($syndicate->minimum_ticket, 0, '.', ' ').' before closing it: backers expect the lead to invest too.');
        $syndicate->update(['status' => 'closed', 'closed_at' => now()]);
        app(RecordAuditEvent::class)->handle('syndicate.closed', $syndicate);
        self::tellBackers($syndicate, $syndicate->name.' is closed to new backers', 'Your money stays in escrow until the round is verified.');
    }

    /** Cancelling withdraws every active backing: unpaid ones end, money in escrow becomes a refund due. */
    public static function cancel(Syndicate $syndicate, string $reason): void
    {
        abort_unless(in_array($syndicate->status, ['draft', 'open', 'closed'], true), 422, 'This syndicate can no longer be cancelled.');
        foreach ($syndicate->backings()->whereIn('status', self::ACTIVE_BACKING)->get() as $backing) {
            $backing->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
            $backing->document?->update(['status' => 'void']);
            app(Escrow::class)->withdrawn($backing);
        }
        $syndicate->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
        app(RecordAuditEvent::class)->handle('syndicate.cancelled', $syndicate, [], ['reason' => $reason]);
        self::tellBackers($syndicate, $syndicate->name.' was cancelled', $reason.' Any money you paid into escrow is refunded by the escrow partner.', true);
    }

    /** After staff verify a round, syndicates in it are invested. */
    public static function roundVerified(FundingRound $round): void
    {
        $ids = $round->commitments()->whereNotNull('syndicate_id')->distinct()->pluck('syndicate_id');
        foreach (Syndicate::whereIn('id', $ids)->get() as $syndicate) {
            $syndicate->update(['status' => 'invested']);
            self::tellBackers($syndicate, $syndicate->name.' is invested in '.$syndicate->venture->name, 'The round is verified. Your share of the holding is on your portfolio.');
        }
    }

    /**
     * S14.3 A backer's look-through share of the syndicate's line in the round: their part of its
     * shares and stake, in proportion to what they paid. Null when the commitment is not a syndicate backing.
     *
     * @return array{shares: int, percent: float, via: string, nomineeReference: string|null}|null
     */
    public static function lookThrough(Commitment $backing, FundingRound $round): ?array
    {
        if ($backing->syndicate_id === null) {
            return null;
        }
        $row = collect($round->cap_table)->first(fn (array $r): bool => ($r['syndicate_id'] ?? null) === $backing->syndicate_id);
        $syndicate = Syndicate::with('nominee')->find($backing->syndicate_id);
        if ($row === null || $syndicate === null || (int) $row['amount'] <= 0) {
            return null;
        }
        $share = $backing->amount / (int) $row['amount'];

        return [
            'shares' => (int) floor((int) $row['new'] * $share), 'percent' => round((float) $row['percent'] * $share, 2),
            'via' => $syndicate->label(), 'nomineeReference' => $syndicate->nominee_reference,
        ];
    }

    /**
     * S15.5 At a checked exit with a value: the syndicate's share of it, and each backer's proceeds.
     * Carry is paid only on profit: on what a backer gets back above what they put in.
     *
     * @return array{value: int, percent: float, gross: int, capital: int, carry: int, net: int, backers: list<array{user_id: int, capital: int, gross: int, carry: int, net: int}>}|null
     */
    public static function exitProceeds(Syndicate $syndicate): ?array
    {
        $exit = VentureExit::where('venture_id', $syndicate->venture_id)->where('status', 'checked')->whereNotNull('value')->first();
        $round = FundingRound::verified()->where('venture_id', $syndicate->venture_id)->latest('closed_at')->get()
            ->first(fn (FundingRound $r): bool => collect($r->cap_table)->contains(fn (array $row): bool => ($row['syndicate_id'] ?? null) === $syndicate->id));
        if ($exit === null || $round === null) {
            return null;
        }
        $row = collect($round->cap_table)->first(fn (array $r): bool => ($r['syndicate_id'] ?? null) === $syndicate->id);
        $percent = (float) ($row['percent'] ?? 0);
        $gross = (int) floor((int) $exit->value * $percent / 100);
        $line = max(1, (int) ($row['amount'] ?? 0));
        $rate = (float) $syndicate->carry_percent / 100;
        $backers = $syndicate->backings()->where('status', 'closed')->where('round_id', $round->id)->get()->map(function (Commitment $b) use ($gross, $line, $rate, $syndicate): array {
            $mine = (int) floor($gross * $b->amount / $line);
            // The lead pays no carry to themselves.
            $carry = $b->user_id === $syndicate->lead_id ? 0 : (int) round(max(0, $mine - $b->amount) * $rate);

            return ['user_id' => $b->user_id, 'capital' => $b->amount, 'gross' => $mine, 'carry' => $carry, 'net' => $mine - $carry];
        })->values()->all();

        return [
            'value' => (int) $exit->value, 'percent' => $percent, 'gross' => $gross, 'capital' => (int) array_sum(array_column($backers, 'capital')),
            'carry' => (int) array_sum(array_column($backers, 'carry')), 'net' => (int) array_sum(array_column($backers, 'net')), 'backers' => $backers,
        ];
    }

    /** S14.3 The lead posts an update; every active backer is told. */
    public static function postUpdate(Syndicate $syndicate, User $lead, string $title, string $body): void
    {
        $syndicate->updates()->create(['user_id' => $lead->id, 'title' => $title, 'body' => $body]);
        app(RecordAuditEvent::class)->handle('syndicate.update_posted', $syndicate, [], ['title' => $title]);
        self::tellBackers($syndicate, $syndicate->name.': '.$title, Str::limit($body, 200));
    }

    private static function tellBackers(Syndicate $syndicate, string $title, string $body, bool $all = false): void
    {
        $statuses = $all ? [...self::ACTIVE_BACKING, 'closed', 'withdrawn'] : [...self::ACTIVE_BACKING, 'closed'];
        foreach ($syndicate->backings()->with('user')->whereIn('status', $statuses)->get()->unique('user_id') as $backing) {
            app(Notifier::class)->send($backing->user, Category::Funding, $title, $body, '/syndicates/'.$syndicate->slug, 'Open syndicate');
        }
    }
}
