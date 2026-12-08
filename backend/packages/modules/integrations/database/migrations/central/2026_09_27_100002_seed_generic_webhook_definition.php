<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the provider-agnostic HTTP webhook definition shipped with the
 * framework (plan §11 — the v1 reference provider).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('integration_definitions')->updateOrInsert(
            ['key' => 'generic_webhook'],
            [
                'display_name' => 'Generic HTTP Webhook',
                'family' => 'attendance_device',
                'protocol' => 'hmac_json',
                'vendor' => 'generic',
                'capabilities' => json_encode(['push', 'health', 'probe']),
                'auth_type' => 'hmac',
                'config_schema' => json_encode([
                    'type' => 'object',
                    'properties' => new stdClass,
                ]),
                'default_config' => json_encode(new stdClass),
                'version' => '1.0.0',
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('integration_definitions')->where('key', 'generic_webhook')->delete();
    }
};
