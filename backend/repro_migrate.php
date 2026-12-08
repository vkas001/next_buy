<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

$paths = [
    database_path('migrations/tenant/00_foundation'),
    database_path('migrations/tenant/01_company'),
];

try {
    Artisan::call('migrate', [
        '--database' => 'central',
        '--path' => $paths,
        '--force' => true,
        '--realpath' => true,
    ]);
    echo 'OK: '.Artisan::output().PHP_EOL;
} catch (Throwable $e) {
    echo 'EXCEPTION: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
    echo $e->getTraceAsString().PHP_EOL;
}
