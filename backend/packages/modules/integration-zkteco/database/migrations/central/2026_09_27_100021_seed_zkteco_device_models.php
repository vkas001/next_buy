<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Curated ZKTeco device-model catalog (central). Some ZKTeco APIs are
 * model/firmware specific, so each row advertises the protocol versions,
 * capabilities and biometric auth modes the model supports; the device form
 * reads this list and the provider gates commands on the selected model.
 *
 * `push_versions` lists the PUSH protocol versions the model family supports
 * (Appendix 6); `auth_modes` is the normalized biometric modality vocabulary
 * used by the integrations module.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach ($this->models() as $index => $model) {
            DB::table('integration_device_models')->updateOrInsert(
                ['definition_key' => 'zkteco', 'key' => $model['key']],
                [
                    'name' => $model['name'],
                    'series' => $model['series'],
                    'capabilities' => json_encode($model['capabilities']),
                    'push_versions' => json_encode($model['push_versions']),
                    'auth_modes' => json_encode($model['auth_modes']),
                    'config_schema' => json_encode(new stdClass),
                    'default_config' => json_encode(new stdClass),
                    'notes' => $model['notes'] ?? null,
                    'is_active' => true,
                    'sort_order' => ($index + 1) * 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        DB::table('integration_device_models')->where('definition_key', 'zkteco')->delete();
    }

    /** @return list<array<string, mixed>> */
    private function models(): array
    {
        $push = ['push', 'pull', 'employees', 'biometrics', 'commands', 'health', 'probe'];
        $pushBasic = ['push', 'pull', 'employees', 'commands', 'health', 'probe'];
        $legacy = ['push', 'pull', 'employees', 'health', 'probe'];

        return [
            ['key' => 'iclock_260', 'name' => 'iClock 260', 'series' => 'iClock', 'capabilities' => $legacy, 'push_versions' => ['2.0.0', '2.2.14'], 'auth_modes' => ['fingerprint', 'card', 'pin'], 'notes' => 'Legacy fingerprint terminal; fingerprint algo ≤ 10.0 (FINGERTMP).'],
            ['key' => 'iclock_660', 'name' => 'iClock 660', 'series' => 'iClock', 'capabilities' => $legacy, 'push_versions' => ['2.0.0', '2.2.14'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
            ['key' => 'iclock_880', 'name' => 'iClock 880', 'series' => 'iClock', 'capabilities' => $legacy, 'push_versions' => ['2.0.0', '2.2.14'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
            ['key' => 'f18', 'name' => 'F18', 'series' => 'F Series', 'capabilities' => $pushBasic, 'push_versions' => ['2.2.14'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
            ['key' => 'f22', 'name' => 'F22', 'series' => 'F Series', 'capabilities' => $pushBasic, 'push_versions' => ['2.2.14'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
            ['key' => 'k40', 'name' => 'K40', 'series' => 'K Series', 'capabilities' => $pushBasic, 'push_versions' => ['2.2.14'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
            ['key' => 'k14', 'name' => 'K14', 'series' => 'K Series', 'capabilities' => $pushBasic, 'push_versions' => ['2.2.14'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
            ['key' => 'mb360', 'name' => 'MB360', 'series' => 'MB Series', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'face', 'card', 'pin']],
            ['key' => 'mb460', 'name' => 'MB460', 'series' => 'MB Series', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'face', 'card', 'pin']],
            ['key' => 'mb560', 'name' => 'MB560', 'series' => 'MB Series', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'face', 'card', 'pin']],
            ['key' => 'g3', 'name' => 'G3', 'series' => 'G Series', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'face', 'card', 'pin']],
            ['key' => 'g3_pro', 'name' => 'G3 Pro', 'series' => 'G Series', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'face', 'card', 'pin']],
            ['key' => 'uface_800', 'name' => 'uFace 800', 'series' => 'uFace', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['face', 'fingerprint', 'card', 'pin']],
            ['key' => 'uface_302', 'name' => 'uFace 302', 'series' => 'uFace', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['face', 'fingerprint', 'card', 'pin']],
            ['key' => 'speedface_v5l', 'name' => 'SpeedFace-V5L', 'series' => 'SpeedFace', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['face', 'fingerprint', 'card', 'pin'], 'notes' => 'Visible-light face; uses BIODATA unified templates.'],
            ['key' => 'speedface_h5l', 'name' => 'SpeedFace-H5L', 'series' => 'SpeedFace', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['face', 'fingerprint', 'card', 'pin']],
            ['key' => 'facedepot_7b', 'name' => 'FaceDepot 7B', 'series' => 'FaceDepot', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['face', 'card', 'pin']],
            ['key' => 'facedepot_7a', 'name' => 'FaceDepot 7A', 'series' => 'FaceDepot', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['face', 'card', 'pin']],
            ['key' => 'proface_x', 'name' => 'ProFace X', 'series' => 'ProFace', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['face', 'fingerprint', 'card', 'pin']],
            ['key' => 'silkbio_101tc', 'name' => 'SilkBio-101TC', 'series' => 'SilkBio', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'face', 'card', 'pin']],
            ['key' => 'horus_e1', 'name' => 'Horus E1', 'series' => 'Horus', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
            ['key' => 'mb2000', 'name' => 'MB2000', 'series' => 'MB Series', 'capabilities' => $push, 'push_versions' => ['2.2.14', '2.4.2'], 'auth_modes' => ['fingerprint', 'card', 'pin']],
        ];
    }
};
