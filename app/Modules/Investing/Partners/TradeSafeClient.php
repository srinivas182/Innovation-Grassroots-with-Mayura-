<?php

namespace App\Modules\Investing\Partners;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * S12.1 TradeSafe's GraphQL API with an OAuth 2.0 client-credentials token (docs.tradesafe.co.za).
 * The sandbox (SIT) and production APIs use different hosts; the token server is shared.
 */
class TradeSafeClient
{
    public const AUTH_URL = 'https://auth.tradesafe.co.za/oauth/token';

    public const SANDBOX_URL = 'https://api-developer.tradesafe.dev/graphql';

    public const LIVE_URL = 'https://api.tradesafe.co.za/graphql';

    public function __construct(private readonly InvestmentPartner $partner) {}

    public function token(): string
    {
        $cacheKey = 'tradesafe-token:'.$this->partner->id.':'.$this->partner->mode.':'.md5($this->partner->credential('client_id'));

        return Cache::remember($cacheKey, now()->addMinutes(50), function (): string {
            $response = Http::asForm()->acceptJson()->timeout(20)->post(self::AUTH_URL, [
                'grant_type' => 'client_credentials',
                'client_id' => $this->partner->credential('client_id'),
                'client_secret' => $this->partner->credential('client_secret'),
            ]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token) || $token === '') {
                throw new RuntimeException('TradeSafe did not issue a token (HTTP '.$response->status().'). Check the client ID and secret.');
            }

            return $token;
        });
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed> the "data" part of the response
     */
    public function query(string $query, array $variables = []): array
    {
        $response = $this->http()->post($this->partner->isLive() ? self::LIVE_URL : self::SANDBOX_URL, ['query' => $query, 'variables' => (object) $variables]);
        $errors = $response->json('errors');
        if (! $response->successful() || is_array($errors) && $errors !== []) {
            $message = is_array($errors) ? (string) ($errors[0]['message'] ?? 'unknown error') : 'HTTP '.$response->status();
            throw new RuntimeException('TradeSafe: '.$message);
        }
        $data = $response->json('data');

        return is_array($data) ? $data : [];
    }

    /** Proves the credentials work: a token, then the documented tokens query. */
    public function test(): string
    {
        $this->query('query tokens { tokens { data { id } } }');

        return 'Connected to TradeSafe '.($this->partner->isLive() ? 'live' : 'sandbox').'.';
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->asJson()->timeout(30);
    }
}
