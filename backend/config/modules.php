<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dev Install All
    |--------------------------------------------------------------------------
    |
    | Development convenience (see .ai/rules and v2-plan-env-package-cdn for
    | the CDN companion). When enabled — and the environment is not production
    | — every plugin module in packages/modules/* is installed for all tenants
    | and available to all companies by default:
    |
    |   - seed:test-environment runs `module:install {key} --force-features`
    |     for every discovered module (migrations + permissions + seeders)
    |   - tenant/company provisioning seeds install rows for EVERY active
    |     app_modules row (not only is_system ones), so tenants created after
    |     seeding get the same treatment
    |
    | Enable in .env with MODULES_DEV_INSTALL_ALL=true. Keep it unset/false in
    | production — there the Module Store / feature gates stay in charge.
    |
    */

    'dev_install_all' => env('MODULES_DEV_INSTALL_ALL', false),

];
