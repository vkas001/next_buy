<?php

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

foreach (['tenant1' => 'tenant', 'tenant1_c2' => 'company'] as $suffix => $label) {
    $db = DB::connection('mysql')->select('SHOW COLUMNS FROM `ibiz_'.$suffix.'`.`model_has_roles`');
    $cols = array_map(fn ($c) => $c->Field, $db);
    echo $label.' model_has_roles: '.implode(', ', $cols).PHP_EOL;

    $db2 = DB::connection('mysql')->select('SHOW COLUMNS FROM `ibiz_'.$suffix.'`.`model_has_permissions`');
    $cols2 = array_map(fn ($c) => $c->Field, $db2);
    echo $label.' model_has_permissions: '.implode(', ', $cols2).PHP_EOL;
}
