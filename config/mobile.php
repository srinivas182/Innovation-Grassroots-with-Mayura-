<?php

/*
| S16 The mobile apps. Raise "minimum_version" to make older apps ask people to update
| (for a security fix or a change the old app cannot handle).
*/

return [
    'minimum_version' => env('MOBILE_MINIMUM_VERSION', '1.0.0'),
    'latest_version' => env('MOBILE_LATEST_VERSION', '1.0.0'),
    'store_urls' => [
        'ios' => env('MOBILE_APP_STORE_URL'),
        'android' => env('MOBILE_PLAY_STORE_URL'),
    ],
    // Seconds a hand-off link to the website stays valid; it works once.
    'handoff_seconds' => 60,
];
