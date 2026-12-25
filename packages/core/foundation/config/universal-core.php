<?php

return [
    'name' => env('UNIVERSAL_CORE_NAME', 'Universal Laravel Core'),
    'version' => env('UNIVERSAL_CORE_VERSION', '0.1.0'),
    'deployment' => [
        'mode' => env('UNIVERSAL_CORE_DEPLOYMENT_MODE', 'self-hosted'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Extension discovery
    |--------------------------------------------------------------------------
    |
    | Only trusted, registered package directories may be scanned by the
    | extension manager. Upload directories must never be executed directly.
    |
    */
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
