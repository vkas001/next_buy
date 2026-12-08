<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the ZKTeco PUSH (iclock) provider definition (plan §11 — brand
 * provider). Capabilities mirror what the ZktecoProvider implements.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('integration_definitions')->updateOrInsert(
            ['key' => 'zkteco'],
            [
                'display_name' => 'ZKTeco (PUSH / iclock)',
                'family' => 'attendance_device',
                'protocol' => 'iclock',
                'vendor' => 'zkteco',
                'capabilities' => json_encode(['push', 'pull', 'employees', 'biometrics', 'commands', 'health', 'probe']),
                'auth_type' => 'device_key',
                'config_schema' => json_encode([
                    'type' => 'object',
                    'properties' => [
                        'comm_key' => ['type' => 'string', 'title' => 'Push communication key', 'description' => 'The key configured on the device (pushcommkey). Leave blank if none.'],
                        'realtime' => ['type' => 'integer', 'enum' => [0, 1], 'title' => 'Realtime upload'],
                        'trans_interval' => ['type' => 'integer', 'title' => 'Transmit interval (minutes)'],
                    ],
                ]),
                'default_config' => json_encode(['realtime' => 1]),
                'version' => '1.0.0',
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('integration_definitions')->where('key', 'zkteco')->delete();
    }
};
