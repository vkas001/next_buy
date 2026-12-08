<?php

use Ibiz\Modules\Setup\Models\CompanyUser;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

tenancy()->initialize('tenant1');
$cm = app(CompanyDatabaseManager::class);
$cm->setCompanyConnection(2, 'tenant1');

$emp = CompanyUser::on('company')->where('username', 'company500')->first();
echo 'guard: '.config('auth.defaults.guard').PHP_EOL;

try {
    $emp->assignRole('User');
    echo 'assignRole OK'.PHP_EOL;
} catch (Throwable $e) {
    echo 'ERR: '.get_class($e).': '.$e->getMessage().PHP_EOL;
}
$emp->refresh();
echo 'roles: '.json_encode($emp->getRoleNames()).PHP_EOL;
echo 'perms: '.count($emp->getAllPermissions()).PHP_EOL;
tenancy()->end();

