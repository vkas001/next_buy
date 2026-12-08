<?php

use Ibiz\Modules\Setup\Models\CompanyUser;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

tenancy()->initialize('tenant1');
$cm = app(CompanyDatabaseManager::class);
$cm->setCompanyConnection(2, 'tenant1');

foreach (Role::on('company')->get(['id', 'name', 'guard_name']) as $r) {
    echo "role {$r->id}: {$r->name} guard={$r->guard_name}\n";
}

$emp = CompanyUser::on('company')->where('username', 'company500')->first();
echo 'employee guard default: '.config('auth.defaults.guard')."\n";
$perm = Permission::on('company')->where('name', 'item:view')->first();
echo 'item:view guard: '.($perm?->guard_name ?? 'null')."\n";
tenancy()->end();

