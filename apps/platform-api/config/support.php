<?php

return [
    'account_erasure_url' => env('SUPPORT_ACCOUNT_ERASURE_URL'),
    'account_erasure_enabled' => env('CUSTOMER_ACCOUNT_DATA_ERASURE_ENABLED', false),
    'account_erasure_tenants' => array_values(array_filter(array_map('trim', explode(',', (string) env('CUSTOMER_ACCOUNT_DATA_ERASURE_TENANTS', ''))))),
    // Owner-attested tenants with no historical Support customer data. Once a
    // Support session is issued, the customer's access marker overrides this.
    'account_erasure_no_support_tenants' => array_values(array_filter(array_map('trim', explode(',', (string) env('CUSTOMER_ACCOUNT_ERASURE_NO_SUPPORT_TENANTS', ''))))),
    'api_url' => env('SUPPORT_API_URL', '/support-api/v1'),
    'realtime_url' => env('SUPPORT_REALTIME_URL', 'ws://localhost:8081'),
    'realtime_key' => env('SUPPORT_REALTIME_KEY', 'newpaotang-support'),
    'jwt' => [
        'issuer' => env('SUPPORT_JWT_ISSUER', 'newpaotang-platform-api'),
        'audience' => env('SUPPORT_JWT_AUDIENCE', 'newpaotang-support'),
        'ttl_seconds' => (int) env('SUPPORT_JWT_TTL_SECONDS', 600),
        'private_key_path' => env('SUPPORT_JWT_PRIVATE_KEY_PATH'),
        'private_key' => env('SUPPORT_JWT_PRIVATE_KEY'),
    ],
    'ingress_secret' => env('PLATFORM_SUPPORT_INGRESS_SECRET'),
];
