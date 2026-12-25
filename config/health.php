<?php

return [
    'checks' => [
        'database' => env('HEALTH_CHECK_DATABASE', true),
        'cache' => env('HEALTH_CHECK_CACHE', false),
    ],
];
