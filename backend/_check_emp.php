<?php

use Ibiz\Modules\Setup\Models\CompanyUser;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

tenancy()->initialize('tenant1');
$cm = app(CompanyDatabaseManager::class);
$cm->setCompanyConnection(2, 'tenant1');
config(['tenant.company_id' => 2]);

$u = CompanyUser::on('company')
    ->where(function ($q) {
        $q->where('username', 'company500')->orWhere('email', 'company500');
    })
    ->first();

if (! $u) {
    echo "EMPLOYEE company500 NOT FOUND in tenant1/company2\n";
} else {
    echo 'found: id='.$u->id.' name='.$u->name.' active='.var_export((bool) $u->is_active, true)."\n";
    echo 'pw_ok(password)='.var_export(Hash::check('password', $u->password), true)."\n";
}
tenancy()->end();

