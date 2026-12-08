<?php

use Ibiz\Modules\Setup\Models\CompanyUser;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;
use Spatie\Permission\Guard;
use Spatie\Permission\Models\Role;

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

tenancy()->initialize('tenant1');
$cm = app(CompanyDatabaseManager::class);
$cm->setCompanyConnection(2, 'tenant1');

$emp = CompanyUser::on('company')->where('username', 'company500')->first();
echo 'guard default: '.Guard::getDefaultName($emp).PHP_EOL;
echo 'guard names: '.json_encode(Guard::getNames($emp)->all()).PHP_EOL;

$m = new ReflectionMethod($emp, 'getDefaultGuardName');
echo 'getDefaultGuardName: '.var_export($m->invoke($emp), true).PHP_EOL;

$role = Role::on('company')->where('name', 'User')->first();
echo 'User role guard: '.$role->guard_name.PHP_EOL;

// Insert pivot WITHOUT guard_name (matching the actual schema)
DB::connection('company')->table('model_has_roles')->insertOrIgnore([
    'role_id' => $role->id,
    'model_type' => get_class($emp),
    'model_id' => $emp->id,
]);
$emp->refresh();
echo 'roles: '.json_encode($emp->getRoleNames()).PHP_EOL;
echo 'perms: '.count($emp->getAllPermissions()).PHP_EOL;
echo 'has item:view: '.var_export($emp->hasPermissionTo('item:view'), true).PHP_EOL;
tenancy()->end();

