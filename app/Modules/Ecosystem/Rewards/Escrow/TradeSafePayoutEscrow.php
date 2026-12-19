<?php

namespace App\Modules\Ecosystem\Rewards\Escrow;

use App\Models\User;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Rewards\PayoutLine;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use App\Modules\Ecosystem\Sponsors\Sponsors;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\TradeSafeClient;
use RuntimeException;

/**
 * S23.3 Ambassador payouts through TradeSafe (docs.tradesafe.co.za): one transaction per run, with the sponsor as
 * buyer, the platform's own token as seller, and each ambassador as a beneficiary paid a fixed amount. Anyone who
 * receives money needs banking details on their TradeSafe token; tokens cannot change banking details, so a new
 * token is made when an ambassador's bank details change.
 *
 * To confirm in TradeSafe's sandbox before go-live, with TradeSafe: the beneficiary role, the fee type for a fixed
 * amount, who pays the escrow fee, and the bank codes. All are editable in Admin → Investment partners (TradeSafe)
 * without a code change; the defaults are below.
 */
class TradeSafePayoutEscrow implements PayoutEscrow
{
    public const BENEFICIARY_ROLE = 'BENEFICIARY_SUB_AGENT';

    public const FEE_TYPE = 'FLAT';

    public const FEE_ALLOCATION = 'BUYER';

    /** Bank names as ambassadors type them → TradeSafe's bank codes. */
    public const BANKS = [
        'absa' => 'ABSA', 'african bank' => 'AFRICAN', 'capitec' => 'CAPITEC', 'discovery' => 'DISCOVERY', 'fnb' => 'FNB', 'first national' => 'FNB',
        'investec' => 'INVESTEC', 'nedbank' => 'NEDBANK', 'standard bank' => 'SBSA', 'tymebank' => 'TYME', 'tyme' => 'TYME', 'bidvest' => 'BIDVEST', 'sasfin' => 'SASFIN',
    ];

    public function __construct(private readonly TradeSafeClient $api, private readonly InvestmentPartner $partner) {}

    public function name(): string
    {
        return $this->partner->name;
    }

    private function setting(string $name, string $default): string
    {
        return $this->partner->credential($name) !== '' ? $this->partner->credential($name) : $default;
    }

    public function open(PayoutRun $run, User $approver): array
    {
        $lines = $run->lines()->with('user')->where('status', 'pending')->where('amount', '>', 0)->get();
        if ($lines->isEmpty()) {
            throw new RuntimeException('There is nothing to pay in this run.');
        }
        $parties = [['token' => $this->sponsorToken($run, $approver), 'role' => 'BUYER'], ['token' => $this->partner->credential('agent_token'), 'role' => 'SELLER']];
        foreach ($lines as $line) {
            $parties[] = ['token' => $this->ambassadorToken($line), 'role' => $this->setting('payout_beneficiary_role', self::BENEFICIARY_ROLE),
                'fee' => (float) $line->amount, 'feeType' => $this->setting('payout_fee_type', self::FEE_TYPE), 'feeAllocation' => 'SELLER'];
        }
        $total = (int) $lines->sum('amount');
        $data = $this->api->query(<<<'GQL'
            mutation transactionCreate($input: CreateTransactionInput) {
              transactionCreate(input: $input) { id state allocations { id } }
            }
            GQL, ['input' => [
            'title' => 'Ambassador rewards: '.$run->organisation->name.', '.$run->label(),
            'description' => 'Run '.$run->escrow_reference.': paid to '.$lines->count().' '.str('ambassador')->plural($lines->count()).' after staff confirm.',
            'industry' => $this->setting('industry', 'GENERAL_GOODS_SERVICES'),
            'currency' => 'ZAR',
            'feeAllocation' => $this->setting('payout_fee_allocation', self::FEE_ALLOCATION),
            'workflow' => 'STANDARD',
            'reference' => (string) $run->escrow_reference,
            'allocations' => ['create' => [['title' => 'Ambassador rewards for '.$run->label(), 'description' => $lines->count().' '.str('ambassador')->plural($lines->count()).', verified actions only',
                'value' => (float) $total, 'daysToDeliver' => 14, 'daysToInspect' => 1]]],
            'parties' => ['create' => $parties],
        ]]);
        $transaction = $data['transactionCreate'] ?? null;
        if (! is_array($transaction) || empty($transaction['id'])) {
            throw new RuntimeException('TradeSafe did not create the transaction.');
        }
        $run->update(['escrow_external_id' => (string) $transaction['id'], 'escrow_state' => (string) ($transaction['state'] ?? 'CREATED')]);
        $link = $this->api->query('mutation checkoutLink($id: ID!) { checkoutLink(transactionId: $id) }', ['id' => (string) $transaction['id']]);
        $url = $link['checkoutLink'] ?? null;

        return ['external_id' => (string) $transaction['id'], 'checkout_url' => is_string($url) && str_starts_with($url, 'https://') ? $url : null];
    }

    public function status(PayoutRun $run): ?string
    {
        $data = $this->api->query('query transaction($id: ID!) { transaction(id: $id) { id state } }', ['id' => (string) $run->escrow_external_id]);
        $state = (string) ($data['transaction']['state'] ?? '');
        $run->update(['escrow_state' => $state]);

        return match ($state) {
            'CREATED', 'PENDING' => 'awaiting',
            'FUNDS_DEPOSITED', 'FUNDS_RECEIVED', 'INITIATED', 'DELIVERED' => 'funded',
            'FUNDS_RELEASED' => 'released',
            default => null,
        };
    }

    public function release(PayoutRun $run): void
    {
        $data = $this->api->query('query transaction($id: ID!) { transaction(id: $id) { id allocations { id } } }', ['id' => (string) $run->escrow_external_id]);
        foreach ((array) ($data['transaction']['allocations'] ?? []) as $allocation) {
            $id = (string) ($allocation['id'] ?? '');
            $this->api->query('mutation allocationStartDelivery($id: ID!) { allocationStartDelivery(id: $id) { id state } }', ['id' => $id]);
            $this->api->query('mutation allocationAcceptDelivery($id: ID!) { allocationAcceptDelivery(id: $id) { id state } }', ['id' => $id]);
        }
        $run->update(['escrow_state' => 'FUNDS_RELEASED']);
    }

    /** The sponsor pays: a token for the approving officer on behalf of the organisation, kept for later runs. */
    private function sponsorToken(PayoutRun $run, User $approver): string
    {
        $sponsor = $run->sponsor ?? throw new RuntimeException('This run has no sponsor organisation.');
        $profile = Sponsors::profile($sponsor);
        if (filled($profile->escrow_token)) {
            return (string) $profile->escrow_token;
        }
        [$given, $family] = array_pad(explode(' ', trim($approver->name), 2), 2, '');
        $data = $this->api->query('mutation tokenCreate($input: TokenInput) { tokenCreate(input: $input) { id } }', ['input' => [
            'user' => ['givenName' => $given, 'familyName' => $family !== '' ? $family : $given, 'email' => $profile->finance_email ?: $approver->email, 'mobile' => (string) $approver->mobile],
            'organization' => ['name' => $sponsor->name, 'tradeName' => $sponsor->name],
        ]]);
        $token = (string) ($data['tokenCreate']['id'] ?? throw new RuntimeException('TradeSafe did not return a token for '.$sponsor->name.'.'));
        $profile->forceFill(['escrow_token' => $token])->save();

        return $token;
    }

    /** An ambassador's token with their bank details; a new one when the details changed since the last token. */
    private function ambassadorToken(PayoutLine $line): string
    {
        $detail = PayoutDetail::where('user_id', $line->user_id)->first();
        $bank = $detail?->bank;
        if ($detail === null || $bank === null || blank($bank['account'] ?? null)) {
            throw new RuntimeException($line->user->name.' has no bank details.');
        }
        $fingerprint = hash('sha256', ($bank['bank'] ?? '').'|'.$bank['account'].'|'.($bank['branch'] ?? ''));
        if (filled($detail->escrow_token) && $detail->escrow_token_for === $fingerprint) {
            return (string) $detail->escrow_token;
        }
        $code = self::bankCode((string) ($bank['bank'] ?? '')) ?? throw new RuntimeException($line->user->name.'\'s bank, '.($bank['bank'] ?? 'unknown').', is not one TradeSafe pays into.');
        [$given, $family] = array_pad(explode(' ', trim($line->user->name), 2), 2, '');
        $data = $this->api->query('mutation tokenCreate($input: TokenInput) { tokenCreate(input: $input) { id } }', ['input' => [
            'user' => ['givenName' => $given, 'familyName' => $family !== '' ? $family : $given, 'email' => $line->user->email, 'mobile' => (string) $line->user->mobile],
            'bankAccount' => ['accountNumber' => (string) $bank['account'], 'accountType' => 'SAVINGS', 'bank' => $code],
        ]]);
        $token = (string) ($data['tokenCreate']['id'] ?? throw new RuntimeException('TradeSafe did not return a token for '.$line->user->name.'.'));
        $detail->forceFill(['escrow_token' => $token, 'escrow_token_for' => $fingerprint])->save();

        return $token;
    }

    public static function bankCode(string $name): ?string
    {
        $name = strtolower(trim($name));
        foreach (self::BANKS as $needle => $code) {
            if (str_contains($name, $needle)) {
                return $code;
            }
        }

        return null;
    }
}
