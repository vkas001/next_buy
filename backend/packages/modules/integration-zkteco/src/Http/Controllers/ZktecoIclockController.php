<?php

declare(strict_types=1);

namespace Ibiz\Modules\IntegrationZkteco\Http\Controllers;

use Ibiz\Modules\Integrations\Models\IntegrationBiometric;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Models\IntegrationDeviceHealth;
use Ibiz\Modules\Integrations\Models\IntegrationDeviceUser;
use Ibiz\Modules\Integrations\Services\IngestPipeline;
use Ibiz\Modules\Integrations\Services\IntegrationConsumerRegistry;
use Ibiz\Modules\Integrations\Services\IntegrationDeviceModelCatalog;
use Ibiz\Modules\IntegrationZkteco\Enums\ZktecoBiometricType;
use Ibiz\Modules\IntegrationZkteco\Support\ZktecoCommandBuilder;
use Ibiz\Modules\IntegrationZkteco\Support\ZktecoProtocol;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * The ZKTeco PUSH (iclock) device endpoints. Reached only after
 * ResolveIntegrationHost (company from the bound host) and VerifyZktecoDevice
 * (pre-registered, key-bound device) have passed.
 *
 * Every response is plain text, matching device firmware expectations.
 */
class ZktecoIclockController extends Controller
{
    public function __construct(
        private readonly ZktecoProtocol $protocol,
        private readonly ZktecoCommandBuilder $commands,
        private readonly IngestPipeline $pipeline,
        private readonly IntegrationDeviceModelCatalog $catalog,
        private readonly IntegrationConsumerRegistry $consumers,
    ) {}

    /** `GET /iclock/cdata` — handshake (`options=all`) and remote attendance. */
    public function cdataGet(Request $request): HttpResponse
    {
        $device = $this->device($request);

        if ($request->query('options') !== null) {
            return $this->handshake($request, $device);
        }

        if ($request->query('table') === 'RemoteAtt') {
            return $this->remoteAttendance($device, trim((string) $request->query('PIN', '')));
        }

        return $this->text('OK');
    }

    /** `POST /iclock/cdata` — data uploads (§11). */
    public function cdataPost(Request $request): HttpResponse
    {
        $device = $this->device($request);
        $body = (string) $request->getContent();

        return match ((string) $request->query('table')) {
            'ATTLOG' => $this->processAttendance($device, $body),
            'OPERLOG' => $this->processOperations($device, $body),
            'BIODATA' => $this->processBioData($device, $body),
            'ATTPHOTO', 'USERPIC', 'BIOPHOTO', 'IDCARD' => $this->text('OK'),
            default => $this->text('OK'),
        };
    }

    /** `GET /iclock/getrequest` — hand out queued commands (§12). */
    public function getRequest(Request $request): HttpResponse
    {
        $device = $this->device($request);
        $payload = $this->commands->describePending($device);

        return $this->text($payload ?? 'OK');
    }

    /** `POST /iclock/devicecmd` — command replies (§13). */
    public function deviceCmd(Request $request): HttpResponse
    {
        $device = $this->device($request);
        $body = (string) $request->getContent();

        foreach ($this->protocol->lines($body) as $line) {
            $reply = $this->protocol->parseCommandReply($line);

            if (! isset($reply['ID'])) {
                continue;
            }

            $this->commands->acknowledge($device, (string) $reply['ID'], (int) ($reply['Return'] ?? 0));
        }

        return $this->text('OK');
    }

    /** `GET|POST /iclock/ping` — heartbeat (§10). */
    public function ping(Request $request): HttpResponse
    {
        $device = $this->device($request);

        IntegrationDeviceHealth::create([
            'device_id' => $device->id,
            'checked_at' => now(),
            'status' => 'online',
        ]);

        return $this->text('OK');
    }

    /** `POST /iclock/exchange` — communication-key exchange (accepted, no-op). */
    public function exchange(Request $request): HttpResponse
    {
        $this->device($request);

        return $this->text('OK');
    }

    /** `GET|POST /iclock/edata` / `/iclock/fdata`. */
    public function edata(Request $request): HttpResponse
    {
        $this->device($request);

        return $this->text('OK');
    }

    /** `GET /iclock/file` — server-to-device file download (not offered). */
    public function file(Request $request): HttpResponse
    {
        return $this->text('OK');
    }

    // -- Handlers ------------------------------------------------------------

    private function handshake(Request $request, IntegrationDevice $device): HttpResponse
    {
        $config = (array) ($device->config ?? []);
        $adminKey = trim((string) ($config['comm_key'] ?? ''));
        $key = (string) $device->secret_encrypted;

        if ($adminKey !== '') {
            // An admin-provisioned push key is authoritative; mirror it into the
            // encrypted device secret (never the plaintext config payload).
            if ($key !== $adminKey) {
                $device->forceFill([
                    'secret_encrypted' => $adminKey,
                    'key_prefix' => substr($adminKey, 0, 8),
                ])->save();
                $device->refresh();
            }

            $key = $adminKey;
        } elseif (empty($config['bound_at'])) {
            // First contact with no provisioned key: issue one and bind the
            // device. The key lives in the encrypted `secret_encrypted` column,
            // never in the client-serialized config (plan §3.7/§14).
            $key = bin2hex(random_bytes(8));
            $config['bound_at'] = now()->toIso8601String();
            $device->forceFill([
                'secret_encrypted' => $key,
                'key_prefix' => substr($key, 0, 8),
                'config' => $config,
            ])->save();
            $device->refresh();
        }

        $options = [
            'ATTLOGStamp' => 'None',
            'OPERLOGStamp' => '9999',
            'ATTPHOTOStamp' => 'None',
            'ErrorDelay' => 30,
            'Delay' => 10,
            'TransTimes' => '00:00;14:05',
            'TransInterval' => 1,
            'TransFlag' => 'TransData AttLog OpLog AttPhoto EnrollUser ChgUser EnrollFP ChgFP FACE UserPic BioPhoto',
            'TimeZone' => is_numeric($device->timezone) ? (int) $device->timezone : 345,
            'Realtime' => 1,
            'Encrypt' => 'None',
            'ServerVer' => '2.4.2',
            'PushProtVer' => $this->negotiatedPushProtVer($device, (string) $request->query('pushver', '')),
            'PushOptionsFlag' => 1,
            'PushOptions' => 'FingerFunOn,FaceFunOn',
            'ATTPHOTOBase64' => 1,
        ];

        // Model-gated multi-bio capability bit strings.
        $model = $this->catalog->find($device->definition_key, $device->device_model_key);

        if ($model !== null && in_array('biometrics', (array) ($model->capabilities ?? []), true)) {
            $options['MultiBioDataSupport'] = '0:1:1:0:0:0:0:0:0:1:0';
            $options['MultiBioPhotoSupport'] = '0:1:1:0:0:0:0:0:0:1:0';
        }

        $serialNumber = trim((string) ($request->query('SN') ?? $device->serial_number ?? $device->external_id));

        return $this->text(
            $this->protocol->buildGetOption($serialNumber, $options, $key),
        );
    }

    private function processAttendance(IntegrationDevice $device, string $body): HttpResponse
    {
        $punches = $this->protocol->normalizeAttendanceLog($device, $body);

        if ($punches === []) {
            return $this->text('OK: 0');
        }

        $results = $this->pipeline->ingest($device, $punches);
        $accepted = count(array_filter($results, static fn ($r): bool => $r->status === 'accepted'));

        return $this->text($this->protocol->okCount($accepted));
    }

    private function processOperations(IntegrationDevice $device, string $body): HttpResponse
    {
        $processed = 0;

        foreach ($this->protocol->parseOperationLog($body) as $record) {
            match ($record['tag']) {
                'USER' => $this->storeDeviceUser($device, $record['fields']),
                'FP' => $this->storeBiometric($device, $record['fields'], 'fingerprint'),
                'FACE' => $this->storeBiometric($device, $record['fields'], 'face'),
                'BIODATA' => $this->storeUnifiedTemplate($device, $record['fields']),
                'OPLOG' => null, // operation audit — no dedicated store in v1
                default => Log::info('zkteco: unhandled OPERLOG record', ['tag' => $record['tag']]),
            };

            $processed++;
        }

        return $this->text($this->protocol->okCount($processed));
    }

    private function processBioData(IntegrationDevice $device, string $body): HttpResponse
    {
        $processed = 0;

        foreach ($this->protocol->parseBioData($body) as $record) {
            $this->storeUnifiedTemplate($device, $record['fields']);
            $processed++;
        }

        return $this->text($this->protocol->okCount($processed));
    }

    private function remoteAttendance(IntegrationDevice $device, string $pin): HttpResponse
    {
        if ($pin === '') {
            return $this->text('OK');
        }

        $mapping = IntegrationDeviceUser::query()
            ->where('device_id', $device->id)
            ->where('device_user_ref', $pin)
            ->first();

        $records = [];

        if ($mapping !== null) {
            $records[] = 'DATA UPDATE USERINFO PIN='.$pin;

            $templates = IntegrationBiometric::query()
                ->where('employee_id', $mapping->employee_id)
                ->where('definition_key', $device->definition_key)
                ->where('modality', 'fingerprint')
                ->get();

            foreach ($templates as $template) {
                $records[] = 'DATA UPDATE FINGERTMP '.'PIN='.$pin.ZktecoProtocol::HT.'FID='.($template->finger_index ?? 0)
                    .ZktecoProtocol::HT.'Size='.strlen((string) $template->template_encrypted)
                    .ZktecoProtocol::HT.'Valid=1'.ZktecoProtocol::HT.'TMP='.$template->template_encrypted;
            }
        }

        $records[] = 'OK';

        return $this->text(implode(ZktecoProtocol::LF, $records));
    }

    // -- Persistence helpers -------------------------------------------------

    /** @param array<string, string> $fields */
    private function storeDeviceUser(IntegrationDevice $device, array $fields): void
    {
        $pin = trim((string) ($fields['PIN'] ?? ''));

        if ($pin === '') {
            return;
        }

        $employeeId = $this->consumers->employeeDirectory()?->resolveEmployeeId($pin);

        IntegrationDeviceUser::updateOrCreate(
            ['device_id' => $device->id, 'device_user_ref' => $pin],
            [
                'employee_id' => $employeeId,
                'status' => 'active',
                'synced_at' => now(),
            ],
        );
    }

    /** @param array<string, string> $fields */
    private function storeBiometric(IntegrationDevice $device, array $fields, string $modality): void
    {
        $pin = trim((string) ($fields['PIN'] ?? ''));
        $template = (string) ($fields['TMP'] ?? '');

        if ($pin === '' || $template === '') {
            return;
        }

        $employeeId = IntegrationDeviceUser::query()
            ->where('device_id', $device->id)
            ->where('device_user_ref', $pin)
            ->value('employee_id');

        if ($employeeId === null) {
            Log::info('zkteco: biometric template received without an employee mapping', [
                'device_id' => $device->id,
                'pin' => $pin,
                'modality' => $modality,
            ]);

            return;
        }

        IntegrationBiometric::updateOrCreate(
            [
                'employee_id' => $employeeId,
                'modality' => $modality,
                'finger_index' => isset($fields['FID']) ? (int) $fields['FID'] : 0,
                'definition_key' => $device->definition_key,
            ],
            [
                'template_format' => 'zk',
                'template_encrypted' => $template,
                'status' => 'active',
                'enrolled_at' => now(),
            ],
        );
    }

    /** @param array<string, string> $fields */
    private function storeUnifiedTemplate(IntegrationDevice $device, array $fields): void
    {
        $pin = trim((string) ($fields['Pin'] ?? $fields['PIN'] ?? ''));
        $template = (string) ($fields['Tmp'] ?? $fields['TMP'] ?? '');

        if ($pin === '' || $template === '') {
            return;
        }

        $type = (int) ($fields['Type'] ?? ZktecoBiometricType::Common->value);

        $employeeId = IntegrationDeviceUser::query()
            ->where('device_id', $device->id)
            ->where('device_user_ref', $pin)
            ->value('employee_id');

        if ($employeeId === null) {
            Log::info('zkteco: unified template received without an employee mapping', [
                'device_id' => $device->id,
                'pin' => $pin,
                'type' => $type,
            ]);

            return;
        }

        IntegrationBiometric::updateOrCreate(
            [
                'employee_id' => $employeeId,
                'modality' => ZktecoBiometricType::modalityFor($type),
                'finger_index' => (int) ($fields['No'] ?? 0),
                'definition_key' => $device->definition_key,
            ],
            [
                'template_format' => 'zk:'.($fields['MajorVer'] ?? '0').'.'.($fields['MinorVer'] ?? '0'),
                'template_encrypted' => $template,
                'status' => 'active',
                'enrolled_at' => now(),
            ],
        );
    }

    // -- Utilities -----------------------------------------------------------

    private function device(Request $request): IntegrationDevice
    {
        /** @var IntegrationDevice $device */
        $device = $request->attributes->get('zkteco_device');

        return $device;
    }

    private function negotiatedPushProtVer(IntegrationDevice $device, string $devicePushVer = ''): string
    {
        $server = '2.4.2';
        $candidates = [$server];

        $model = $this->catalog->find($device->definition_key, $device->device_model_key);

        foreach ((array) ($model->push_versions ?? []) as $version) {
            if (version_compare((string) $version, '2.2.14', '>=')) {
                $candidates[] = (string) $version;
            }
        }

        // The two sides act on the lower of the two versions (Appendix 6).
        if ($devicePushVer !== '' && version_compare($devicePushVer, '2.2.14', '>=')) {
            $candidates[] = $devicePushVer;
        }

        usort($candidates, static fn (string $a, string $b): int => version_compare($a, $b));

        return $candidates[0] ?? $server;
    }

    private function text(string $body): HttpResponse
    {
        return response($body, 200)
            ->header('Content-Type', 'text/plain')
            ->header('Connection', 'close')
            ->header('Cache-Control', 'no-store')
            ->header('Pragma', 'no-cache');
    }
}
