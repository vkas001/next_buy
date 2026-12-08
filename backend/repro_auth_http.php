<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

// Create/issue a token for a central user with the right scope/role.
$user = User::query()->first() ?? User::factory()->create();
// Issue a token and force its tenant_id to match the request.
$token = $user->createToken('repro')->accessToken;
$tokenModel = $user->tokens()->latest()->first();
$tokenModel->forceFill(['tenant_id' => 'tenant1'])->save();
echo 'token ready (tenant_id: tenant1)'.PHP_EOL;

// Build a real HTTP request exactly like the frontend does: provisionDatabase.
$request = Request::create(
    '/api/tenant/companies/1/database/provision',
    'POST',
    [],
    [],
    [],
    ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_X_TENANT_ID' => 'tenant1', 'CONTENT_TYPE' => 'application/json'],
    json_encode([])
);

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

try {
    $response = $kernel->handle($request);
    echo 'HTTP '.$response->getStatusCode().PHP_EOL;
    echo substr($response->getContent(), 0, 800).PHP_EOL;
} catch (Throwable $e) {
    echo 'EXCEPTION: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
    foreach (array_slice(explode("\n", $e->getTraceAsString()), 0, 25) as $line) {
        echo '  '.$line.PHP_EOL;
    }
}
