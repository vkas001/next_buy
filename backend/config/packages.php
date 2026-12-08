<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Package CDN URL (REQUIRED)
    |--------------------------------------------------------------------------
    |
    | Base URL for module bundle distribution. Module manifests store relative
    | paths; the API resolves them against this base at serve time.
    | This value MUST be set in .env — the app will not boot without it.
    |
    | Example: https://packages.ibiz.dev
    |
    */

    'cdn_url' => env('PACKAGES_CDN_URL'),

    /*
    |--------------------------------------------------------------------------
    | Package Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration for the subscription package system.
    | You can define default values and package-related settings here.
    |
    */

    'default_package' => env('DEFAULT_PACKAGE', 'basic'),

    'trial_days' => env('PACKAGE_TRIAL_DAYS', 14),

    'trial_package' => env('TRIAL_PACKAGE', 'standard'),

    'grace_period_days' => env('PACKAGE_GRACE_PERIOD_DAYS', 3),

    /*
    |--------------------------------------------------------------------------
    | Feature Categories
    |--------------------------------------------------------------------------
    |
    | Define the available feature categories for organizing package features.
    |
    */

    'feature_categories' => [
        'accounting' => 'Accounting & Finance',
        'operations' => 'Operations',
        'reporting' => 'Reporting & Analytics',
        'hr' => 'Human Resources',
        'integrations' => 'Integrations',
        'branding' => 'Branding',
        'support' => 'Support',
        'security' => 'Security',
        'general' => 'General',
    ],

];
