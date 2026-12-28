<?php

namespace App\Modules\Platform\Billing\Events;

use App\Modules\Platform\Billing\Models\Invoice;

/** S55 An invoice was paid: lets other modules act on one-off invoices (Idea Bank fees). */
final class InvoicePaid
{
    public function __construct(public readonly Invoice $invoice) {}
}
