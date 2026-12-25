<?php

return [
    'name' => env('UNIVERSAL_CORE_NAME', 'Universal Laravel Core'),
    'version' => env('UNIVERSAL_CORE_VERSION', '0.1.0'),

    /*
    |--------------------------------------------------------------------------
    | Extension discovery
    |--------------------------------------------------------------------------
    |
    | Only trusted, registered package directories may be scanned by the
    | extension manager. Upload directories must never be executed directly.
    |
    */
    'security' => [
        'webhook_timestamp_tolerance_seconds' => 300,
    ],

    'licensing' => [
        'public_key' => env('UNIVERSAL_CORE_LICENSE_PUBLIC_KEY', ''),
    ],

    'integrations' => [
        'payments' => [],
        'notifications' => [],
        'backups' => [],
    ],

    'extensions' => [
        'paths' => [
            base_path('packages'),
        ],
    ],
];
