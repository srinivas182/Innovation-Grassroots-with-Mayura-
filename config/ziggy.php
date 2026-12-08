<?php

/*
| S10.2 Route names sent to the browser. Everyone except staff gets the "app" group, which leaves
| out the back-office routes (about a fifth of the list), so every page is lighter on mobile data.
*/

return [
    'groups' => [
        'app' => ['*', '!*.admin.*', '!admin.*', '!ignition.*', '!sanctum.*', '!storage.*'],
    ],
];
