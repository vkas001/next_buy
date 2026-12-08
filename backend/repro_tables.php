<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$cfg = config('database.connections.central');
$cfg['database'] = 'ibiz_tenant1_c1';
config(['database.connections.company' => $cfg]);
DB::purge('company');

// List all tables in the company DB
try {
    $tables = collect(DB::connection('company')->select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0])->sort()->values();
    echo 'tables ('.count($tables).'): '.$tables->implode(', ').PHP_EOL;
} catch (Throwable $e) {
    echo 'table list failed: '.$e->getMessage().PHP_EOL;
}

// List applied migrations
try {
    $migs = collect(DB::connection('company')->select('SELECT migration FROM migrations ORDER BY id'))->pluck('migration');
    echo 'migrations ('.count($migs).'):'.PHP_EOL;
    foreach ($migs as $m) {
        echo '  '.$m.PHP_EOL;
    }
} catch (Throwable $e) {
    echo 'migration list failed: '.$e->getMessage().PHP_EOL;
}
