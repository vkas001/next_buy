<?php

return [
    /*
    | Default SMS provider when a company has no `ntf_sms_settings` row.
    | Providers are resolved through the SMS provider registry.
    */
    'sms' => [
        'default' => env('SMS_PROVIDER', 'log'),

        'providers' => [
            'log' => [],

            'sparrow' => [
                'endpoint' => env('SPARROW_SMS_ENDPOINT', 'http://api.sparrowsms.com/v2/sms/'),
            ],

            'twilio' => [
                'endpoint' => env('TWILIO_SMS_ENDPOINT', 'https://api.twilio.com/2010-04-01/Accounts'),
            ],
        ],
    ],

    /*
    | Default push provider when a company has no `ntf_push_settings` row.
    | Providers are resolved through the push provider registry.
    */
    'push' => [
        'default' => env('PUSH_PROVIDER', 'log'),

        'providers' => [
            'log' => [],

            'fcm' => [
                'endpoint' => env('FCM_ENDPOINT', 'https://fcm.googleapis.com'),
            ],

            'apns' => [
                'endpoint' => env('APNS_ENDPOINT', 'https://api.push.apple.com'),
            ],
        ],
    ],

    /*
    | Default webhook sender when a company configures an endpoint. The URL and
    | encrypted secret come from the company's `ntf_webhook_settings` row.
    */
    'webhook' => [
        'default' => env('WEBHOOK_SENDER', 'http'),

        'providers' => [
            'http' => [],
        ],
    ],
];
