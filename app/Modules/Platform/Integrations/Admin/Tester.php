<?php

namespace App\Modules\Platform\Integrations\Admin;

use App\Models\User;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\TradeSafeClient;
use App\Modules\Platform\Billing\Gateways\PayFastGateway;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use App\Modules\Platform\Integrations\Drivers\HuruBackgroundCheck;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * S21.4 "Send test" for each integration: a real call with the saved keys, timed, and a plain-language result.
 * Tests never change platform data; the email and WhatsApp tests go only to the address or number the admin types.
 */
final class Tester
{
    /** @return array{ok: bool|null, message: string, ms: int} */
    public static function run(string $key, ?IntegrationSetting $s, ?string $to, User $admin): array
    {
        $start = microtime(true);
        try {
            [$ok, $message] = match ($key) {
                'brevo' => self::brevo($s, $to ?: (string) $admin->email),
                'smtp' => self::smtp($s, $to ?: (string) $admin->email),
                'anthropic' => self::anthropic($s),
                'whatsapp' => self::whatsapp($s, $to ?: (string) $admin->mobile),
                'google', 'facebook' => self::signin($key, $s),
                'jitsi' => self::http(rtrim($s?->value('base_url') ?: 'https://meet.jit.si', '/')),
                'huru' => self::huru($s),
                default => PaymentMethod::where('key', $key)->exists() ? self::payment($key) : self::escrow($key),
            };
        } catch (ConnectionException) {
            [$ok, $message] = [false, 'Could not reach the service. Check the server’s internet access and firewall, then try again.'];
        } catch (RequestException $e) {
            [$ok, $message] = [false, self::explain($e->response->status(), (string) $e->response->body())];
        } catch (Throwable $e) {
            [$ok, $message] = [false, mb_strimwidth($e->getMessage(), 0, 300, '…')];
        }
        $ms = (int) round((microtime(true) - $start) * 1000);

        return ['ok' => $ok, 'message' => $message, 'ms' => $ms];
    }

    /** Turns an HTTP failure into a sentence an administrator can act on. */
    public static function explain(int $status, string $body): string
    {
        $detail = mb_strimwidth(trim((string) (json_decode($body, true)['message'] ?? '')), 0, 160, '…');
        $reason = match (true) {
            $status === 401 => 'The key was not accepted. Copy it again from the provider’s dashboard.',
            $status === 403 => 'The provider refused the request. Check the key’s permissions and any IP allow-list on the provider’s side.',
            $status === 404 => 'The address was not found. Check the account or ID fields.',
            $status === 429 => 'Too many requests. Wait a minute and try again.',
            $status >= 500 => 'The provider is having problems. Try again later.',
            default => 'The provider answered with an error.',
        };

        return $reason.' (HTTP '.$status.($detail !== '' ? ': '.$detail : '').')';
    }

    /** @return array{0: bool, 1: string} */
    private static function brevo(?IntegrationSetting $s, string $to): array
    {
        $key = (string) $s?->value('api_key');
        if ($key === '') {
            return [false, 'Add the API key first.'];
        }
        $account = Http::withHeaders(['api-key' => $key])->acceptJson()->timeout(15)->get('https://api.brevo.com/v3/account');
        if ($account->status() === 401) {
            return [false, 'Brevo says the API key is not valid (401). Copy it again from Brevo → SMTP & API → API keys.'];
        }
        if ($account->failed()) {
            return [false, 'Brevo: '.self::explain($account->status(), (string) $account->body())];
        }
        $response = Http::withHeaders(['api-key' => $key])->acceptJson()->timeout(20)->post(BrevoTransport::URL, [
            'sender' => ['email' => $s?->value('sender_email') ?: config('mail.from.address'), 'name' => $s?->value('sender_name') ?: config('app.name')],
            'to' => [['email' => $to]], 'subject' => 'Grassroots Enterprise: test email',
            'htmlContent' => '<p>This is a test from Admin → Integrations. If you can read it, platform email works.</p>',
        ]);
        if ($response->failed()) {
            return [false, 'Brevo refused the email ('.$response->status().'): '.(string) $response->json('message', 'no reason given').'. Check that the sender is verified in Brevo → Senders.'];
        }

        return [true, 'Brevo accepted the email to '.$to.' (message id '.(string) $response->json('messageId').'). Check the inbox and the spam folder.'];
    }

    /** @return array{0: bool, 1: string} */
    private static function smtp(?IntegrationSetting $s, string $to): array
    {
        if ($s === null || $s->value('host') === '') {
            return [false, 'Add the SMTP host first.'];
        }
        config(['mail.mailers.integration_test' => ['transport' => 'smtp', 'host' => $s->value('host'), 'port' => (int) ($s->value('port') ?: 587),
            'username' => $s->value('username') ?: null, 'password' => $s->value('password') ?: null, 'scheme' => $s->value('encryption') === 'ssl' ? 'smtps' : null, 'timeout' => 15]]);
        Mail::mailer('integration_test')->raw('This is a test from Admin → Integrations. If you can read it, platform email works.', function ($m) use ($s, $to): void {
            $m->to($to)->subject('Grassroots Enterprise: test email')->from($s->value('sender_email') ?: (string) config('mail.from.address'), $s->value('sender_name') ?: null);
        });

        return [true, 'The SMTP server accepted the email to '.$to.'. Check the inbox and the spam folder.'];
    }

    /** @return array{0: bool, 1: string} */
    private static function anthropic(?IntegrationSetting $s): array
    {
        $key = (string) $s?->value('api_key');
        if ($key === '') {
            return [false, 'Add the API key first.'];
        }
        $model = $s?->value('model') ?: (string) config('services.anthropic.model');
        $response = Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->acceptJson()->timeout(30)
            ->post(rtrim((string) config('services.anthropic.url', 'https://api.anthropic.com'), '/').'/v1/messages', [
                'model' => $model, 'max_tokens' => 20, 'messages' => [['role' => 'user', 'content' => 'Reply with the single word OK.']],
            ]);
        if ($response->failed()) {
            return [false, 'The AI service answered '.$response->status().': '.(string) $response->json('error.message', 'no reason given')];
        }
        $text = trim((string) $response->json('content.0.text'));

        return [true, 'Model '.$model.' replied "'.mb_strimwidth($text, 0, 40).'".'];
    }

    /** @return array{0: bool, 1: string} */
    private static function whatsapp(?IntegrationSetting $s, string $to): array
    {
        if ($s === null || $s->value('token') === '' || $s->value('phone_number_id') === '') {
            return [false, 'Add the access token and phone number ID first.'];
        }
        $number = ltrim(MobileNumber::normalise($to) ?? $to, '+');
        $response = Http::withToken($s->value('token'))->acceptJson()->timeout(20)
            ->post(sprintf('https://graph.facebook.com/%s/%s/messages', config('services.whatsapp.version', 'v21.0'), $s->value('phone_number_id')), [
                'messaging_product' => 'whatsapp', 'to' => $number, 'type' => 'template', 'template' => ['name' => 'hello_world', 'language' => ['code' => 'en_US']],
            ]);
        if ($response->failed()) {
            return [false, 'Meta answered '.$response->status().': '.(string) $response->json('error.message', 'no reason given')];
        }

        return [true, 'Meta accepted a test message to +'.$number.' (the "hello_world" template).'];
    }

    /** @return array{0: bool|null, 1: string} */
    private static function signin(string $provider, ?IntegrationSetting $s): array
    {
        if ($s === null || $s->value('client_id') === '' || $s->value('client_secret') === '') {
            return [false, 'Add the client ID and secret first.'];
        }

        return [null, 'Saved. Open the sign-in page in a private window and press the '.ucfirst($provider).' button to finish the check. Callback URL: '.config("services.{$provider}.redirect")];
    }

    /** @return array{0: bool, 1: string} */
    /**
     * S52 Registers the platform's postback address with HURU; a pass means the key works and HURU will send capture
     * notices and reports back to the platform.
     *
     * @return array{0: bool, 1: string}
     */
    private static function huru(?IntegrationSetting $s): array
    {
        if ($s === null || $s->value('api_key') === '' || $s->value('webhook_token') === '') {
            return [false, 'Save the API key and a postback secret first.'];
        }
        config(['services.huru.key' => $s->value('api_key'), 'services.huru.base_url' => rtrim($s->value('base_url') ?: (string) config('services.huru.base_url'), '/')]);
        $url = route('identity.webhooks.huru', ['token' => $s->value('webhook_token')]);
        (new HuruBackgroundCheck)->setup($url);

        return [true, 'HURU accepted the key and will send capture notices and reports to '.preg_replace('#/webhooks/huru/.+$#', '/webhooks/huru/••••', $url).'.'];
    }

    /** @return array{0: bool, 1: string} */
    private static function http(string $url): array
    {
        $response = Http::timeout(10)->get($url);

        return $response->successful() ? [true, $url.' answered '.$response->status().'.'] : [false, $url.' answered '.$response->status().'.'];
    }

    /**
     * S23.1 An escrow partner's test: an OAuth token, then the tokens query. A pass counts towards going live.
     *
     * @return array{0: bool, 1: string}
     */
    private static function escrow(string $key): array
    {
        $partner = InvestmentPartner::where('key', $key)->where('driver', 'tradesafe')->first();
        abort_if($partner === null, 404);
        if (! $partner->isConfigured()) {
            return [false, 'Fill in the client ID, client secret and your TradeSafe token first, and save.'];
        }
        $message = (new TradeSafeClient($partner))->test();
        $partner->forceFill(['test_passed_at' => now()])->save();

        return [true, $message.' Your token, '.$partner->credential('agent_token').', is used as the platform\'s party in transactions.'];
    }

    /** @return array{0: bool|null, 1: string} */
    private static function payment(string $key): array
    {
        $method = PaymentMethod::where('key', $key)->first();
        abort_if($method === null, 404);
        if (! $method->isConfigured()) {
            return [false, 'Fill in every credential first.'];
        }
        $sandbox = $method->mode === 'sandbox';

        switch ($key) {
            case 'paystack':
                $r = Http::withToken($method->credential('secret_key'))->acceptJson()->timeout(15)->get('https://api.paystack.co/balance');

                return $r->successful() ? [true, 'Paystack accepted the secret key ('.($sandbox ? 'test' : 'live').' account).']
                    : [false, 'Paystack answered '.$r->status().': '.(string) $r->json('message', 'no reason given')];
            case 'payfast':
                $timestamp = now()->format('Y-m-d\TH:i:s');
                $headers = ['merchant-id' => $method->credential('merchant_id'), 'version' => 'v1', 'timestamp' => $timestamp];
                $headers['signature'] = PayFastGateway::apiSignature($headers, $method->credential('passphrase'));
                $r = Http::withHeaders($headers)->timeout(15)->get('https://api.payfast.co.za/ping'.($sandbox ? '?testing=true' : ''));

                return $r->successful() ? [true, 'PayFast accepted the merchant ID and passphrase ('.($sandbox ? 'sandbox' : 'live').').']
                    : [false, 'PayFast answered '.$r->status().'. Check the merchant ID and passphrase, and that the passphrase is set in PayFast.'];
            case 'eft':
                return [true, 'Bank transfer needs no keys: an administrator confirms each payment under Billing.'];
            default:
                return [null, 'Saved. '.$method->label.' is checked on the first sandbox payment: buy a membership with the sandbox card to finish the check.'];
        }
    }
}
