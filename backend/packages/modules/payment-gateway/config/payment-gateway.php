<?php

return [
    /*
    | Default gateway to use when no specific gateway is requested.
    | Must be one of the keys in the gateway_definitions table.
    */
    'default' => env('PAYMENT_GATEWAY_DEFAULT', 'manual'),

    /*
    | Central platform gateway credentials (used for tenant-realm payments).
    | These are overridden by the central_payment_gateway_settings DB table
    | when configured. The .env values below are fallback defaults.
    */
    'central' => [
        'khalti' => [
            'secret_key' => env('KHALTI_SECRET_KEY', ''),
        ],
        'esewa' => [
            'product_code' => env('ESEWA_PRODUCT_CODE', ''),
            'secret_key' => env('ESEWA_SECRET_KEY', ''),
        ],
        'connectips' => [
            'merchant_id' => env('CONNECTIPS_MERCHANT_ID', ''),
            'app_id' => env('CONNECTIPS_APP_ID', ''),
            'app_name' => env('CONNECTIPS_APP_NAME', ''),
            'password' => env('CONNECTIPS_PASSWORD', ''),
            'base_url' => env('CONNECTIPS_BASE_URL', 'https://sit.connectips.com'),
            'credential_pfx_path' => env('CONNECTIPS_PFX_PATH', ''),
            'credential_pfx_pass' => env('CONNECTIPS_PFX_PASS', ''),
        ],
    ],

    /*
    | Callback URLs — the auth-exempt public endpoints registered with gateways.
    */
    'callbacks' => [
        'khalti' => env('KHALTI_CALLBACK_URL', '/api/v2/payments/callback/khalti'),
        'esewa' => env('ESEWA_CALLBACK_URL', '/api/v2/payments/callback/esewa'),
        'connectips' => env('CONNECTIPS_CALLBACK_URL', '/api/v2/payments/callback/connectips'),
    ],
];
