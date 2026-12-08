<?php
/**
 * Debug script to check broadcast auth.
 * Run: php scripts_debug_broadcast.php
 */
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

echo "=== Checking tenant1 token ===\n";

// Check oauth_access_tokens for tenant1
$tokens = DB::table('oauth_access_tokens')
    ->where('tenant_id', 'tenant1')
    ->orderByDesc('created_at')
    ->limit(3)
    ->get();

foreach ($tokens as $token) {
    echo "Token ID: {$token->id}\n";
    echo "  user_id: {$token->user_id}\n";
    echo "  tenant_id: {$token->tenant_id}\n";
    echo "  company_id: " . ($token->company_id ?? 'null') . "\n";
    echo "  created_at: {$token->created_at}\n";
    echo "\n";
}

echo "=== Checking tenant1 users ===\n";
$tenant = Tenant::find('tenant1');
if ($tenant) {
    tenancy()->initialize($tenant);
    $users = User::query()->limit(3)->get(['id', 'name', 'username', 'email']);
    foreach ($users as $u) {
        echo "User ID: {$u->id}, name: {$u->name}, username: {$u->username}\n";
    }
    tenancy()->end();
}
