<?php

namespace App\Modules\Identity\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Support\CriminalScreening;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * S52 HURU postbacks: "this person's fingerprints are captured" and "here is the report". The secret in the address
 * (set under Admin → Integrations) proves the call is from our HURU account; the person is found by the check
 * reference or, for capture notices, by their ID number among the people we are waiting for.
 */
class HuruWebhookController extends Controller
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        $secret = (string) config('services.huru.webhook_token');
        abort_if($secret === '' || ! hash_equals($secret, $token), 404);
        abort_unless(CriminalScreening::enabled(), 404);

        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all() ?: $request->all();
        $event = CriminalScreening::provider()->webhook($payload);
        $check = $this->find($event['reference'], $event['identifier']);
        if ($check === null || $event['type'] === null) {
            return response()->json(['ok' => true, 'matched' => false]);
        }
        if ($event['type'] === 'captured') {
            CriminalScreening::captured($check);
        } elseif ($event['result'] !== null) {
            CriminalScreening::receive($check, $event['result']);
        }

        return response()->json(['ok' => true, 'matched' => true]);
    }

    private function find(?string $reference, ?string $identifier): ?MemberCheck
    {
        if ($reference !== null && ($byRef = MemberCheck::where('criminal_reference', $reference)->first()) !== null) {
            return $byRef;
        }
        if ($reference !== null && preg_match('/^GE-(\d+)$/', $reference, $m)) {
            return MemberCheck::find((int) $m[1]);
        }
        if ($identifier === null) {
            return null;
        }

        // ID numbers are encrypted at rest, so compare among the few checks that are waiting on the provider.
        return MemberCheck::whereIn('criminal_status', ['awaiting_capture', 'ready', 'ordered', 'failed'])->whereNotNull('criminal_id_number')->get()
            ->first(fn (MemberCheck $c): bool => hash_equals((string) $c->criminal_id_number, $identifier));
    }
}
