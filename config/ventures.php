<?php

/*
| Platform fees shown to founders before they submit a pitch, and to investors
| before they commit. Changing these values changes what is displayed.
*/

return [
    'fees' => [
        'listing_fee' => (int) env('VENTURES_LISTING_FEE', 0),
        'success_fee_percent' => (float) env('VENTURES_SUCCESS_FEE_PERCENT', 5),
        'investor_fee_percent' => (float) env('VENTURES_INVESTOR_FEE_PERCENT', 0),
    ],
];
