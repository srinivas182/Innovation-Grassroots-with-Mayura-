<?php

namespace App\Modules\Investing\Escrow\Drivers;

use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\TradeSafeClient;
use RuntimeException;

/**
 * S12.2 Escrow through TradeSafe (docs.tradesafe.co.za): a token for the investor, a transaction with
 * one allocation and the investor as buyer and the venture as seller, the hosted checkout link, and
 * delivery started and accepted on release. Release happens only after staff verify the round; the
 * investor agreed to it when they signed the commitment letter.
 *
 * To confirm in TradeSafe's sandbox before go-live: token creation is enabled for our account (their
 * docs say on request), and the industry, fee-allocation and workflow values (defaults below, editable
 * in Admin → Investment partners) match our agreement.
 */
class TradeSafeEscrow implements EscrowDriver
{
    public const INDUSTRY = 'GENERAL_GOODS_SERVICES';

    public const FEE_ALLOCATION = 'SELLER';

    public const WORKFLOW = 'STANDARD';

    public function __construct(private readonly TradeSafeClient $api, private readonly InvestmentPartner $partner) {}

    private function setting(string $name, string $default): string
    {
        return $this->partner->credential($name) !== '' ? $this->partner->credential($name) : $default;
    }

    public function open(EscrowPayment $payment): void
    {
        $commitment = $payment->commitment;
        $venture = $commitment->venture;
        $investor = $commitment->user;
        $seller = (string) $venture->escrow_token;
        if ($seller === '') {
            throw new RuntimeException("Add {$venture->name}'s TradeSafe token (its payout account) in Admin → Escrow first.");
        }

        $buyer = $payment->buyer_token ?? EscrowPayment::where('buyer_token', '!=', null)
            ->whereHas('commitment', fn ($q) => $q->where('user_id', $investor->id))->value('buyer_token');
        if ($buyer === null) {
            [$given, $family] = array_pad(explode(' ', trim($investor->name), 2), 2, '');
            $data = $this->api->query('mutation tokenCreate($input: TokenInput) { tokenCreate(input: $input) { id } }', ['input' => ['user' => [
                'givenName' => $given, 'familyName' => $family !== '' ? $family : $given, 'email' => $investor->email, 'mobile' => (string) $investor->mobile,
            ]]]);
            $buyer = (string) ($data['tokenCreate']['id'] ?? throw new RuntimeException('TradeSafe did not return a token for the investor.'));
        }

        $data = $this->api->query(<<<'GQL'
            mutation transactionCreate($input: CreateTransactionInput) {
              transactionCreate(input: $input) { id state allocations { id } }
            }
            GQL, ['input' => [
            'title' => 'Investment in '.$venture->name,
            'description' => "Commitment {$payment->reference}: released to {$venture->name} after the round is verified.",
            'industry' => $this->setting('industry', self::INDUSTRY),
            'currency' => 'ZAR',
            'feeAllocation' => $this->setting('fee_allocation', self::FEE_ALLOCATION),
            // S15.1 A milestone plan uses TradeSafe's milestone workflow.
            'workflow' => Milestones::published($venture) !== null ? $this->setting('milestone_workflow', 'MILESTONE') : $this->setting('workflow', self::WORKFLOW),
            'reference' => $payment->reference,
            'allocations' => ['create' => $this->allocations($payment)],
            'parties' => ['create' => $this->parties($buyer, $seller, $payment)],
        ]]);
        $transaction = $data['transactionCreate'] ?? null;
        if (! is_array($transaction) || empty($transaction['id'])) {
            throw new RuntimeException('TradeSafe did not create the transaction.');
        }
        $allocations = array_values(array_map(fn ($a): string => (string) ($a['id'] ?? ''), (array) ($transaction['allocations'] ?? [])));
        // S15.1 One allocation per milestone, in the plan's order.
        $byMilestone = null;
        if (($plan = Milestones::published($venture)) !== null) {
            $byMilestone = [];
            foreach ($plan->milestones->values() as $i => $m) {
                $byMilestone[(string) $m->id] = $allocations[$i] ?? '';
            }
        }
        $payment->update([
            'external_id' => (string) $transaction['id'], 'allocation_id' => $allocations[0] ?? '', 'allocation_ids' => $byMilestone,
            'buyer_token' => $buyer, 'partner_state' => (string) ($transaction['state'] ?? 'CREATED'),
        ]);
    }

    /**
     * One allocation for the whole amount, or (S15.1) one per milestone of the published plan, so
     * each can be released on its own. The last milestone takes any rounding difference.
     *
     * @return list<array<string, mixed>>
     */
    private function allocations(EscrowPayment $payment): array
    {
        $venture = $payment->commitment->venture;
        $plan = Milestones::published($venture);
        if ($plan === null) {
            return [[
                'title' => 'Investment of R'.number_format($payment->amount, 0, '.', ' '), 'description' => 'Shares in '.$venture->name.' under the signed commitment letter',
                'value' => $payment->amount, 'daysToDeliver' => 60, 'daysToInspect' => 7,
            ]];
        }
        $rows = [];
        $left = $payment->amount;
        foreach ($plan->milestones as $i => $m) {
            $value = $i === $plan->milestones->count() - 1 ? $left : $m->shareOf($payment->amount);
            $left -= $value;
            $days = $m->due_on === null ? 60 : max(7, (int) now()->diffInDays($m->due_on) + 90);
            $rows[] = ['title' => 'Milestone '.$m->position.': '.$m->title, 'description' => $m->evidence_required, 'value' => $value, 'daysToDeliver' => $days, 'daysToInspect' => 7];
        }

        return $rows;
    }

    /**
     * Investor as buyer, venture as seller and, when there is a success fee, the platform as agent:
     * TradeSafe then deducts the fee from the venture's payout (S13.1).
     *
     * @return list<array<string, mixed>>
     */
    private function parties(string $buyer, string $seller, EscrowPayment $payment): array
    {
        $parties = [['token' => $buyer, 'role' => 'BUYER'], ['token' => $seller, 'role' => 'SELLER']];
        if ((float) $payment->success_fee_percent > 0) {
            $parties[] = [
                'token' => $this->partner->credential('agent_token'), 'role' => 'AGENT', 'fee' => (float) $payment->success_fee_percent,
                'feeType' => $this->setting('agent_fee_type', 'PERCENT'), 'feeAllocation' => $this->setting('agent_fee_allocation', 'SELLER'),
            ];
        }

        return $parties;
    }

    public function checkoutUrl(EscrowPayment $payment): ?string
    {
        $data = $this->api->query('mutation checkoutLink($id: ID!) { checkoutLink(transactionId: $id) }', ['id' => $payment->external_id]);
        $url = $data['checkoutLink'] ?? null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : throw new RuntimeException('TradeSafe did not return a checkout link.');
    }

    public function status(EscrowPayment $payment): ?string
    {
        $data = $this->api->query('query transaction($id: ID!) { transaction(id: $id) { id state } }', ['id' => $payment->external_id]);
        $state = (string) ($data['transaction']['state'] ?? '');
        $payment->update(['partner_state' => $state]);

        return match ($state) {
            'CREATED', 'PENDING' => 'awaiting_payment',
            'FUNDS_DEPOSITED', 'FUNDS_RECEIVED', 'INITIATED', 'DELIVERED' => 'funds_received',
            'FUNDS_RELEASED' => 'released',
            // Cancelled or declined transactions are left for staff to look at in Admin → Escrow.
            default => null,
        };
    }

    public function release(EscrowPayment $payment, ?string $allocation = null): bool
    {
        $id = (string) ($allocation ?? $payment->allocation_id);
        if ($id === '') {
            throw new RuntimeException('This payment has no TradeSafe allocation.');
        }
        $this->api->query('mutation allocationStartDelivery($id: ID!) { allocationStartDelivery(id: $id) { id state } }', ['id' => $id]);
        $this->api->query('mutation allocationAcceptDelivery($id: ID!) { allocationAcceptDelivery(id: $id) { id state } }', ['id' => $id]);

        return true;
    }
}
