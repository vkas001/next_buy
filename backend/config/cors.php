<?php

return [

    'paths' => ['api/*', 'tenant/*'],

    'allowed_methods' => ['*'],

    // 1. REMOVE the '*' and the regex from here.
    // If you need specific exact domains (like a standalone frontend), put them here.
    'allowed_origins' => env('CORS_ALLOWED_ORIGINS')
        ? explode(',', env('CORS_ALLOWED_ORIGINS'))
        : [],

    'allowed_origins_patterns' => env('CORS_ALLOWED_ORIGINS_PATTERNS')
        ? explode(',', env('CORS_ALLOWED_ORIGINS_PATTERNS'))
        : [],
    // 3. Your custom tenant headers are perfectly fine here.
    'allowed_headers' => ['*', 'X-Tenant', 'X-Tenant-ID', 'X-Company-ID', 'X-Branch-ID', 'X-Fiscal-Year-ID'],

    'exposed_headers' => [],

    'max_age' => 3600,

    // 4. This will now work safely because allowed_origins doesn't contain '*'
    'supports_credentials' => true,

];
