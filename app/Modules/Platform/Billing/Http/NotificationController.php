<?php

namespace App\Modules\Platform\Billing\Http;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\Gateways\GatewayManager;
use App\Modules\Platform\Billing\Gateways\InvalidNotification;
use App\Modules\Platform\Billing\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/** Payment notifications from the gateways (no session, no CSRF token: each is verified instead). */
class NotificationController extends Controller
{
    public function __invoke(Request $request, string $method, GatewayManager $gateways, Billing $billing): Response
    {
        try {
            $result = $gateways->for($method)->verify($request);
        } catch (InvalidNotification|InvalidArgumentException $e) {
            Log::warning('Rejected payment notification', ['method' => $method, 'reason' => $e->getMessage(), 'ip' => $request->ip()]);

            return response('Rejected', 400);
        }

        $invoice = Invoice::where('reference', $result->reference)->first();
        if ($invoice === null) {
            Log::warning('Payment notification for an unknown invoice', ['method' => $method, 'reference' => $result->reference]);

            return response('Unknown reference', 404);
        }
        $billing->record($invoice, $method, $result);

        return response('OK', 200);
    }
}
