<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

// Mimic exactly what CompanyDatabaseManager does, in an HTTP-ish context.
$paths = array_map(fn (string $f) => database_path("migrations/tenant/{$f}"), [
    '00_foundation', '01_company', '02_accounting', '03_inventory', '04_stock',
    '05_voucher', '06_sales', '07_tax', '08_bill_sundry', '09_purchase',
    '12_promotion', '13_nepal', '14_terminal', '16_document',
    '17_cbms', '18_ird', '19_webhooks', '21_triggers',
]);

echo 'booted. running migrate...'.PHP_EOL;

try {
    Artisan::call('migrate', [
        '--database' => 'central',
        '--path' => $paths,
        '--force' => true,
        '--realpath' => true,
    ]);
    echo 'migrate OK'.PHP_EOL;
} catch (Throwable $e) {
    echo 'migrate FAILED: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
}

try {
    Artisan::call('db:seed', [
        '--database' => 'central',
        '--class' => 'Ibiz\Modules\Masters\Database\Seeders\MastersDatabaseSeeder',
        '--force' => true,
    ]);
    Artisan::call('db:seed', [
        '--database' => 'central',
        '--class' => 'Database\Seeders\CompanyDatabaseSeeder',
        '--force' => true,
    ]);
    echo 'db:seed OK'.PHP_EOL;
} catch (Throwable $e) {
    echo 'db:seed FAILED: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
}
