<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// tenant connection clone for inspection
config(['database.connections.tenant' => config('database.connections.central')]);
DB::purge('tenant');

$tenant = Tenant::query()->first();
tenancy()->initialize($tenant);

$companyId = 1;
$manager = app(CompanyDatabaseManager::class);
$dbName = $manager->databaseName($companyId, $tenant->id);

echo "db: {$dbName}".PHP_EOL;

// Drop whatever partial state exists so provision runs from scratch.
if ($manager->exists($companyId, $tenant->id)) {
    $manager->drop($companyId, $tenant->id);
    echo 'dropped existing DB'.PHP_EOL;
}

try {
    $manager->provision($companyId, $tenant->id, 'Manjushree Polyclinic');
    echo 'PROVISION OK'.PHP_EOL;
} catch (Throwable $e) {
    echo 'PROVISION FAILED: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
    echo $e->getTraceAsString().PHP_EOL;
    exit(1);
}

// Verify
try {
    $tables = collect(DB::connection('tenant')->select("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'companies'", [$dbName]));
    echo 'companies table exists: '.var_export(count($tables) > 0, true).PHP_EOL;
    $rows = DB::connection('tenant')->select("SELECT COUNT(*) AS c FROM `{$dbName}`.`companies`");
    echo 'companies rows: '.$rows[0]->c.PHP_EOL;
    $bill = DB::connection('tenant')->select("SELECT COUNT(*) AS c FROM `{$dbName}`.`bill_sundry_types`");
    echo 'bill_sundry_types rows: '.$bill[0]->c.PHP_EOL;
} catch (Throwable $e) {
    echo 'VERIFY FAILED: '.$e->getMessage().PHP_EOL;
}
