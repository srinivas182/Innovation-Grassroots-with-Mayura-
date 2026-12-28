<?php

namespace App\Modules\Platform\Integrations\Drivers;

use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Platform\Integrations\Contracts\BackgroundCheckProvider;
use App\Modules\Platform\Integrations\Data\ScreeningResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * S52 HURU (huru.co.za): SAPS fingerprint criminal record checks through Afiswitch. People have their fingerprints
 * captured once, free, at a PostNet or Jetline store; the platform then orders checks by ID number.
 *
 * Flow, from HURU's API overview: register postback URLs (core/setup), look the person up (core/search), ask to be told
 * when they are captured if they are not yet (core/notifyme), order the check (core/order), and read the result from
 * the postback or core/results. HURU's detailed field list is only in its portal, so every field name read here is
 * kept in this one class, read leniently, and anything not understood with certainty goes to HQ to read ("needs review").
 * Adjust the names below once the account's API documentation is available.
 */
class HuruBackgroundCheck implements BackgroundCheckProvider
{
    public function label(): string
    {
        return 'HURU: fingerprint check against SAPS, ordered from the platform';
    }

    public function canRequest(): bool
    {
        return (string) config('services.huru.key') !== '';
    }

    public function automatic(): bool
    {
        return (bool) config('services.huru.automatic', false);
    }

    public function refreshMonths(): int
    {
        return max(1, (int) config('services.huru.refresh_months', 12));
    }

    public function prepare(MemberCheck $check): string
    {
        $id = $this->identifier($check);
        $found = $this->http()->post('core/search', ['identifier' => $id])->throw()->json() ?? [];
        if ($this->captured($found)) {
            $this->remember($check, ['profileref' => $this->first($found, ['profileref', 'data.profileref', 'profile.ref'])]);

            return 'ready';
        }
        // Not captured yet: HURU tells us (free) when the person has been to a store.
        $this->http()->post('core/notifyme', ['identifier' => $id])->throw();

        return 'awaiting_capture';
    }

    public function request(MemberCheck $check): array
    {
        $body = array_filter([
            'identifier' => $this->identifier($check),
            'profileref' => $check->criminal_raw['profileref'] ?? null,
            'reference' => 'GE-'.$check->id,
            'turnaround' => config('services.huru.turnaround') ?: null,
        ]);
        $answer = $this->http()->post('core/order', $body)->throw()->json() ?? [];
        $reference = (string) ($this->first($answer, ['reference', 'orderref', 'order_ref', 'order.reference', 'orderid', 'order_id', 'id', 'data.reference']) ?? 'GE-'.$check->id);
        $payment = $this->first($answer, ['payment_url', 'paymentlink', 'payment_link', 'paylink', 'data.payment_url']);

        return ['reference' => $reference, 'payment_url' => is_string($payment) ? $payment : null];
    }

    public function fetch(MemberCheck $check): ?ScreeningResult
    {
        if ($check->criminal_reference === null) {
            return null;
        }
        $answer = $this->http()->post('core/results', ['reference' => $check->criminal_reference, 'identifier' => $this->identifier($check)])->throw()->json() ?? [];
        $report = isset($answer[0]) && is_array($answer[0]) ? $answer[0] : $answer;

        return $this->pending($report) ? null : $this->read($report, $check->criminal_reference);
    }

    public function webhook(array $payload): array
    {
        $identifier = $this->first($payload, ['identifier', 'idnumber', 'id_number', 'candidate.identifier', 'data.identifier']);
        $reference = $this->first($payload, ['reference', 'orderref', 'order_ref', 'order.reference', 'data.reference']);
        // A capture notice (core/notifyme) carries "loaded"; anything with a result field is a report.
        if (array_key_exists('loaded', $payload) || $this->first($payload, ['data.loaded']) !== null) {
            return ['type' => $this->captured($payload) ? 'captured' : null, 'identifier' => is_scalar($identifier) ? (string) $identifier : null,
                'reference' => null, 'result' => null];
        }
        if ($this->first($payload, ['result', 'outcome', 'status', 'report.result', 'data.result']) !== null) {
            $ref = is_scalar($reference) ? (string) $reference : '';

            return ['type' => 'result', 'identifier' => is_scalar($identifier) ? (string) $identifier : null, 'reference' => $ref !== '' ? $ref : null,
                'result' => $this->read($payload, $ref)];
        }

        return ['type' => null, 'identifier' => null, 'reference' => null, 'result' => null];
    }

    /** Registers the platform's postback address with HURU (Admin → Integrations → Test does this). */
    public function setup(string $postbackUrl): void
    {
        $this->http()->post('core/setup', ['reportpostback' => $postbackUrl, 'notifypostback' => $postbackUrl, 'postback_url' => $postbackUrl])->throw();
    }

    /** @param array<string, mixed> $report */
    private function read(array $report, string $reference): ScreeningResult
    {
        $value = strtolower(trim((string) json_encode($this->first($report, ['result', 'outcome', 'report.result', 'data.result', 'status']) ?? '')));
        $value = trim($value, '"');
        // Words HURU and other SAPS screening reports use. Anything else is left for HQ to read.
        $result = match (true) {
            (bool) preg_match('/\b(no record|no criminal record|clear|no match|negative|not found)\b/', $value) => 'clear',
            (bool) preg_match('/\b(record found|criminal record|match|hit|positive|convict)/', $value) => 'record',
            default => null,
        };
        $note = $this->first($report, ['note', 'notes', 'detail', 'details', 'summary', 'report.summary']);

        return new ScreeningResult($result, $reference !== '' ? $reference : 'HURU', is_string($note) ? mb_substr($note, 0, 500) : null, $this->pdf($report),
            array_diff_key($report, array_flip(['report', 'pdf', 'document', 'file'])));
    }

    /** @param array<string, mixed> $report */
    private function pdf(array $report): ?string
    {
        $inline = $this->first($report, ['pdf', 'report.pdf', 'document', 'file', 'report']);
        if (is_string($inline) && strlen($inline) > 100 && ($bytes = base64_decode($inline, true)) !== false && str_starts_with($bytes, '%PDF')) {
            return $bytes;
        }
        $url = $this->first($report, ['report_url', 'pdf_url', 'url', 'report.url']);
        if (is_string($url) && str_starts_with($url, 'https://')) {
            $file = $this->http()->get($url);

            return $file->successful() && str_starts_with($file->body(), '%PDF') ? $file->body() : null;
        }

        return null;
    }

    /** @param array<string, mixed> $report */
    private function pending(array $report): bool
    {
        $status = strtolower((string) json_encode($this->first($report, ['status', 'state', 'data.status']) ?? ''));

        return $report === [] || (bool) preg_match('/pending|processing|awaiting|in progress|booked/', $status) && $this->first($report, ['result', 'outcome']) === null;
    }

    /** @param array<string, mixed> $data */
    private function captured(array $data): bool
    {
        $flag = $this->first($data, ['loaded', 'captured', 'found', 'data.loaded', 'data.captured']);
        if ($flag !== null) {
            return filter_var($flag, FILTER_VALIDATE_BOOLEAN) || $flag === 1;
        }

        return $this->first($data, ['profileref', 'data.profileref']) !== null;
    }

    /**
     * The first of several possible field names that has a value.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private function first(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            $value = data_get($data, $key);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $values */
    private function remember(MemberCheck $check, array $values): void
    {
        $check->update(['criminal_raw' => array_filter(($check->criminal_raw ?? []) + $values, fn ($v) => $v !== null)]);
    }

    private function identifier(MemberCheck $check): string
    {
        $id = (string) $check->criminal_id_number;
        if ($id === '') {
            throw new RuntimeException('No South African ID number for this person.');
        }

        return $id;
    }

    private function http(): PendingRequest
    {
        $key = (string) config('services.huru.key');

        return Http::baseUrl(rtrim((string) config('services.huru.base_url', 'https://business.huru.co.za/api'), '/').'/')
            ->withToken($key)->withHeaders(['X-API-Key' => $key])->acceptJson()->asJson()->timeout(20)->retry(2, 500, throw: false);
    }
}
