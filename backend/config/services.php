<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'nrb' => [
        'base_url' => env('NRB_FOREX_API_BASE_URL', 'https://www.nrb.org.np/api/forex/v1/'),
        'timeout' => env('NRB_FOREX_API_TIMEOUT', 15),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Document rendering
    'print_renderer' => [
        'enabled' => env('PRINT_RENDERER_ENABLED', false),
        'chrome_path' => env('CHROME_PATH'),
    ],

    // Nepal IRD PAN lookup (https://ird.gov.np/pan-search/).
    //
    // The IRD page is protected by an origin-bound invisible reCAPTCHA a server
    // cannot satisfy, so the lookup is driven by a headless Node + Playwright
    // sidecar (tools/ird-pan-search.mjs) invoked through Symfony Process.
    'ird' => [
        'node_binary' => env('IRD_NODE_BINARY', 'node'),
        'script' => env('IRD_PAN_SCRIPT', base_path('tools/ird-pan-search.mjs')),
        'timeout' => (int) env('IRD_PAN_TIMEOUT', 60),
        'headful' => (bool) env('IRD_PAN_HEADFUL', false),
    ],

    // Nepal IRD Central Billing Monitoring System (CBMS)
    //
    // Test and live URLs are deliberately configured with separate keys and
    // there is no cross-environment fallback. IRD may use one official API URL
    // for both modes and distinguish them by issued credentials, so equal URL
    // values are valid when they were configured explicitly.
    'cbms' => [
        'test_url' => env('CBMS_TEST_URL'),
        'live_url' => env('CBMS_LIVE_URL'),
        'timeout' => (int) env('CBMS_HTTP_TIMEOUT', 20),
        'connect_timeout' => (int) env('CBMS_CONNECT_TIMEOUT', 5),
    ],

];
