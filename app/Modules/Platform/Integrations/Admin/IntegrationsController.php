<?php

namespace App\Modules\Platform\Integrations\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S21.4 Admin → Integrations: connect, switch on, test and watch every outside service from one page. */
class IntegrationsController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('admin');
        $saved = IntegrationSetting::all()->keyBy('key');
        $tests = DB::table('integration_tests')->latest('id')->limit(40)->get();
        $last = $tests->groupBy('key')->map(fn ($rows) => $rows->first());

        $cards = [];
        foreach (Catalog::ITEMS as $key => $item) {
            /** @var IntegrationSetting|null $s */
            $s = $saved->get($key);
            $cards[] = [
                'key' => $key, 'group' => $item['group'], 'label' => $item['label'], 'summary' => $item['summary'], 'initials' => $item['initials'], 'tone' => $item['tone'],
                'docs' => $item['docs'], 'enabled' => (bool) $s?->enabled, 'kind' => 'setting',
                'fields' => collect($item['fields'])->map(fn (array $f, string $name): array => ['name' => $name, 'label' => $f[0], 'secret' => $f[1], 'hint' => $f[2] ?? null,
                    'value' => $s === null ? '' : self::show($s->value($name), $f[1])])->values()->all(),
                'status' => self::status($s !== null && collect(array_keys($item['fields']))->contains(fn (string $f): bool => $s->value($f) !== ''), (bool) $s?->enabled,
                    $s?->last_test_ok, self::fallback($key)),
                'lastTest' => $s?->last_tested_at ? ['ok' => $s->last_test_ok, 'message' => $s->last_test_message, 'at' => $s->last_tested_at->diffForHumans()] : null,
                'testTo' => in_array($key, ['brevo', 'smtp'], true) ? 'email' : ($key === 'whatsapp' ? 'mobile' : null),
                'dns' => in_array($key, ['brevo', 'smtp'], true) && $s?->value('sender_email') ? self::dns($s->value('sender_email'), $key === 'brevo') : null,
            ];
        }
        foreach (PaymentMethod::orderBy('sort')->get() as $m) {
            $t = $last->get($m->key);
            $cards[] = [
                'key' => $m->key, 'group' => 'payments', 'label' => $m->label, 'summary' => self::PAYMENT_SUMMARY[$m->key] ?? 'Payments', 'initials' => strtoupper(mb_substr($m->key, 0, 2)),
                'tone' => ['payfast' => 'red', 'paystack' => 'blue', 'peach' => 'orange', 'ozow' => 'violet', 'eft' => 'green'][$m->key] ?? 'slate',
                'docs' => '', 'enabled' => $m->enabled, 'kind' => 'payment', 'mode' => $m->mode,
                'fields' => collect(PaymentMethod::FIELDS[$m->key] ?? [])->map(fn (array $f, string $name): array => ['name' => $name, 'label' => $f[0], 'secret' => $f[1], 'hint' => null,
                    'value' => self::show($m->credential($name), $f[1])])->values()->all(),
                'status' => self::status($m->isConfigured() && ($m->key === 'eft' || $m->credentials !== null), $m->enabled, $t === null ? null : (bool) $t->ok, false, $m->mode === 'sandbox'),
                'lastTest' => $t === null ? null : ['ok' => (bool) $t->ok, 'message' => $t->message, 'at' => Carbon::parse($t->created_at)->diffForHumans()],
                'testTo' => null, 'dns' => null,
            ];
        }

        return Inertia::render('admin/integrations', [
            'cards' => $cards,
            'groups' => ['email' => 'Email', 'payments' => 'Payments', 'ai' => 'AI', 'messaging' => 'Messaging', 'signin' => 'Sign-in', 'video' => 'Video calls'],
            'builtIn' => [
                ['label' => 'SMS', 'text' => config('integrations.sms.driver') === 'fake' ? 'Test mode: messages go to the demo inbox. A South African SMS provider is connected at go-live.' : 'Live'],
                ['label' => 'Identity checks (KYC)', 'text' => config('integrations.kyc.driver') === 'fake' ? 'Test mode: results are simulated until the provider account is approved.' : 'Live'],
                ['label' => 'Signing', 'text' => 'Built in: documents are signed with a one-time code; no outside service needed.'],
            ],
            'history' => $tests->take(20)->map(fn ($t): array => ['key' => $t->key, 'label' => Catalog::ITEMS[$t->key]['label'] ?? ucfirst($t->key), 'ok' => (bool) $t->ok,
                'message' => $t->message, 'ms' => (int) $t->duration_ms, 'at' => Carbon::parse($t->created_at)->diffForHumans()])->values(),
            'result' => session('integrationTest'),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        Gate::authorize('admin');
        $item = Catalog::item($key);
        $rules = ['enabled' => ['boolean']];
        foreach ($item['fields'] as $name => $f) {
            $rules['values.'.$name] = ['nullable', 'string', 'max:500'];
        }
        if ($key === 'brevo' || $key === 'smtp') {
            $rules['values.sender_email'] = ['nullable', 'email', 'max:200'];
        }
        if ($key === 'jitsi') {
            $rules['values.base_url'] = ['nullable', 'url:https', 'max:200'];
        }
        if ($key === 'anthropic') {
            $rules['values.monthly_cap'] = ['nullable', 'integer', 'min:0', 'max:1000000'];
        }
        $data = $request->validate($rules, ['values.sender_email.email' => 'Use a full email address, for example hello@yourdomain.co.za.']);

        $setting = IntegrationSetting::firstOrNew(['key' => $key]);
        $values = $setting->credentials ?? [];
        foreach ($item['fields'] as $name => [$label, $secret]) {
            $value = trim((string) ($data['values'][$name] ?? ''));
            // Masked secrets come back as "••••1234": keep the stored value unless a new one is typed.
            if ($secret && ($value === '' || str_starts_with($value, '••••'))) {
                continue;
            }
            $values[$name] = $value;
        }
        $enabled = $request->boolean('enabled');
        $required = $item['required'];
        $missing = array_filter($required, fn (string $n): bool => ($values[$n] ?? '') === '');
        if ($enabled && $missing !== []) {
            return back()->withErrors(['values' => 'Fill in '.implode(', ', array_map(fn (string $n): string => strtolower($item['fields'][$n][0]), $missing)).' before switching it on.']);
        }
        /** @var User $admin */
        $admin = $request->user();
        $setting->fill(['enabled' => $enabled, 'updated_by' => $admin->id]);
        $setting->credentials = $values;
        $setting->save();
        Overrides::forget();
        // Never the values themselves: only which integration changed and whether it is on.
        app(RecordAuditEvent::class)->handle('integration.updated', $setting, [], ['key' => $key, 'enabled' => $enabled]);

        return back()->with('status', 'integration-saved');
    }

    public function test(Request $request, string $key): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['to' => ['nullable', 'string', 'max:200']]);
        abort_unless(isset(Catalog::ITEMS[$key]) || PaymentMethod::where('key', $key)->exists(), 404);
        /** @var User $admin */
        $admin = $request->user();
        $result = $this->runTest($key, $data['to'] ?? null, $admin);

        return back()->with('integrationTest', ['key' => $key] + $result);
    }

    public function testAll(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        /** @var User $admin */
        $admin = $request->user();
        $keys = IntegrationSetting::where('enabled', true)->pluck('key')->merge(PaymentMethod::where('enabled', true)->pluck('key'));
        $passed = 0;
        foreach ($keys as $key) {
            // Email and WhatsApp tests go to the administrator running them.
            $passed += $this->runTest((string) $key, null, $admin)['ok'] === false ? 0 : 1;
        }

        return back()->with('integrationTest', ['key' => 'all', 'ok' => $passed === $keys->count(), 'message' => $passed.' of '.$keys->count().' switched-on integrations passed.', 'ms' => 0]);
    }

    /** @return array{ok: bool|null, message: string, ms: int} */
    private function runTest(string $key, ?string $to, User $admin): array
    {
        $setting = IntegrationSetting::where('key', $key)->first();
        $result = Tester::run($key, $setting, $to, $admin);
        DB::table('integration_tests')->insert(['key' => $key, 'ok' => $result['ok'] !== false, 'message' => mb_strimwidth($result['message'], 0, 490, '…'),
            'duration_ms' => $result['ms'], 'user_id' => $admin->id, 'created_at' => now()]);
        $setting?->update(['last_tested_at' => now(), 'last_test_ok' => $result['ok'] !== false, 'last_test_message' => mb_strimwidth($result['message'], 0, 490, '…')]);
        Overrides::forget();
        app(RecordAuditEvent::class)->handle('integration.tested', $setting, [], ['key' => $key, 'ok' => $result['ok']]);

        return $result;
    }

    private const PAYMENT_SUMMARY = ['payfast' => 'Cards, Instant EFT and SnapScan', 'paystack' => 'Cards, bank and Apple Pay', 'peach' => 'Cards and EFT',
        'ozow' => 'Instant EFT', 'eft' => 'Bank transfer, confirmed by an administrator'];

    private static function show(string $value, bool $secret): string
    {
        if (! $secret || $value === '') {
            return $value;
        }

        return '••••'.mb_substr($value, -4);
    }

    /** @return array{text: string, tone: string} */
    private static function status(bool $configured, bool $enabled, ?bool $lastOk, bool $fallback, bool $sandbox = false): array
    {
        return match (true) {
            $enabled && $lastOk === false => ['text' => 'Failing', 'tone' => 'red'],
            $enabled && $sandbox => ['text' => 'Sandbox', 'tone' => 'amber'],
            $enabled => ['text' => $lastOk ? 'Connected' : 'On, not tested', 'tone' => $lastOk ? 'green' : 'blue'],
            $configured => ['text' => 'Saved, off', 'tone' => 'slate'],
            $fallback => ['text' => 'Set on the server', 'tone' => 'blue'],
            default => ['text' => 'Not set up', 'tone' => 'slate'],
        };
    }

    /** Configured in the server's .env instead (before this page existed). */
    private static function fallback(string $key): bool
    {
        return match ($key) {
            'anthropic' => config('integrations.ai.driver') === 'anthropic',
            'whatsapp' => config('integrations.whatsapp.driver') === 'meta',
            'google', 'facebook' => filled(config("services.{$key}.client_id")),
            'brevo', 'smtp' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'jitsi' => true,
            default => false,
        };
    }

    /**
     * SPF, DKIM and DMARC for the sender's domain, so email lands in the inbox. Cached for ten minutes.
     *
     * @return array{domain: string, checks: list<array{label: string, ok: bool, hint: string}>}
     */
    private static function dns(string $email, bool $brevo): array
    {
        $domain = strtolower((string) substr(strrchr($email, '@') ?: '@', 1));

        return Cache::remember('integration_dns.'.$domain, 600, function () use ($domain, $brevo): array {
            $txt = fn (string $host): array => array_map(fn (array $r): string => (string) ($r['txt'] ?? ''), (array) (@dns_get_record($host, DNS_TXT) ?: []));
            $cname = fn (string $host): bool => (array) (@dns_get_record($host, DNS_CNAME) ?: []) !== [];
            $spf = collect($txt($domain))->first(fn (string $t): bool => str_starts_with($t, 'v=spf1'));
            $dkim = $brevo
                ? $cname('brevo1._domainkey.'.$domain) || $txt('brevo._domainkey.'.$domain) !== [] || $txt('mail._domainkey.'.$domain) !== []
                : $txt('default._domainkey.'.$domain) !== [] || $txt('selector1._domainkey.'.$domain) !== [] || $cname('selector1._domainkey.'.$domain);
            $dmarc = collect($txt('_dmarc.'.$domain))->first(fn (string $t): bool => str_starts_with($t, 'v=DMARC1'));

            return ['domain' => $domain, 'checks' => [
                ['label' => 'SPF record', 'ok' => $spf !== null && (! $brevo || str_contains($spf, 'brevo')),
                    'hint' => $spf === null ? 'Add a TXT record on '.$domain.': v=spf1 include:spf.brevo.com ~all' : ($brevo && ! str_contains($spf, 'brevo') ? 'Add include:spf.brevo.com to your SPF record: '.$spf : $spf)],
                ['label' => 'DKIM record', 'ok' => $dkim, 'hint' => $dkim ? 'Found' : ($brevo ? 'Copy the DKIM records from Brevo → Senders, domains → Authenticate into Cloudflare DNS.' : 'Add the DKIM record your email provider gives you.')],
                ['label' => 'DMARC record', 'ok' => $dmarc !== null, 'hint' => $dmarc ?? 'Add a TXT record on _dmarc.'.$domain.': v=DMARC1; p=none; rua=mailto:dmarc@'.$domain],
            ]];
        });
    }
}
