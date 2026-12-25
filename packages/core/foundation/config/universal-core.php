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
        'maximum_artifact_bytes' => (int) env('UNIVERSAL_CORE_EXTENSION_MAXIMUM_ARTIFACT_BYTES', 52428800),
        'maximum_expanded_bytes' => 268435456,
        'maximum_file_bytes' => 33554432,
        'maximum_archive_entries' => 2000,
        'maximum_compression_ratio' => 100,
        'public_keys' => array_filter([
            'default' => env('UNIVERSAL_CORE_EXTENSION_PUBLIC_KEY'),
        ]),
        'paths' => [
            base_path('packages'),
            env('UNIVERSAL_CORE_EXTENSION_INSTALL_PATH', storage_path('app/private/extensions/installed')),
        ],
        'install_path' => env('UNIVERSAL_CORE_EXTENSION_INSTALL_PATH', storage_path('app/private/extensions/installed')),
        'staging_path' => storage_path('app/private/extensions/staging'),
    ],
];
