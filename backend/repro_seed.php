<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;

$tenant = Tenant::query()->first();
if (! $tenant) {
    exit("no tenant\n");
}
tenancy()->initialize($tenant);

$companyId = 1;
$manager = app(CompanyDatabaseManager::class);
$dbName = $manager->databaseName($companyId, $tenant->id);

echo "db: {$dbName}".PHP_EOL;
echo 'exists: '.var_export($manager->exists($companyId, $tenant->id), true).PHP_EOL;
echo 'fully provisioned: '.var_export($manager->isFullyProvisioned($companyId, $tenant->id), true).PHP_EOL;

// Migration count in the existing company DB
try {
    $cnt = collect(DB::connection('tenant')->select("SELECT COUNT(*) AS c FROM `{$dbName}`.`migrations`"))->first()->c;
    echo "applied migrations: {$cnt}".PHP_EOL;
} catch (Throwable $e) {
    echo 'migrations query failed: '.$e->getMessage().PHP_EOL;
}

// Now run seed explicitly against the existing company DB
try {
    $manager->seed($companyId, $tenant->id, 'Manjushree Polyclinic');
    echo 'seed OK'.PHP_EOL;
} catch (Throwable $e) {
    echo 'seed FAILED: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
    foreach (array_slice(explode("\n", $e->getTraceAsString()), 0, 40) as $line) {
        echo '  '.$line.PHP_EOL;
    }
}
