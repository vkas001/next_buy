<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;

$manager = app(CompanyDatabaseManager::class);
$paths = $manager->companyMigrationPaths();

$total = 0;
$unique = [];
foreach ($paths as $p) {
    $files = glob($p.'/*_*.php') ?: [];
    echo basename($p).': '.count($files).PHP_EOL;
    $total += count($files);
    foreach ($files as $f) {
        $unique[basename($f, '.php')] = 1;
    }
}
echo 'TOTAL: '.$total.PHP_EOL;
echo 'UNIQUE: '.count($unique).PHP_EOL;
echo 'companyMigrationPaths:'.PHP_EOL;
foreach ($paths as $p) {
    echo '  '.$p.PHP_EOL;
}
