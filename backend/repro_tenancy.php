<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;

// Find a real tenant from the central DB.
$tenant = Tenant::query()->first();
if (! $tenant) {
    echo "no tenant found\n";
    exit(1);
}
echo "tenant: {$tenant->id}".PHP_EOL;

// Initialize tenancy the way the middleware does.
tenancy()->initialize($tenant);

$companyId = 1;
$manager = app(CompanyDatabaseManager::class);

try {
    $manager->migrate($companyId, $tenant->id);
    echo 'migrate OK'.PHP_EOL;
} catch (Throwable $e) {
    echo 'migrate FAILED: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
    $prev = $e->getPrevious();
    if ($prev) {
        echo '  previous: '.get_class($prev).' :: '.$prev->getMessage().PHP_EOL;
    }
}
