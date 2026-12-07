<?php

namespace App\Modules\Platform\Billing\Gateways;

use RuntimeException;

/** A gateway notification failed verification (signature, amount or source). */
class InvalidNotification extends RuntimeException {}
