<?php

namespace App\Modules\Platform\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One payment attempt reported by a gateway or confirmed by an administrator.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $payment_method
 * @property string|null $gateway_reference
 * @property string $status
 * @property int $amount_cents
 * @property string|null $message
 * @property Carbon $created_at
 */
class Payment extends Model
{
    protected $fillable = ['invoice_id', 'payment_method', 'gateway_reference', 'status', 'amount_cents', 'message'];
}
