<?php

declare(strict_types=1);

namespace Ibiz\Modules\IntegrationZkteco\Http\Middleware;

use Closure;
use Ibiz\Modules\Integrations\Enums\DeviceStatus;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\IntegrationZkteco\Provider\ZktecoProvider;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates an inbound ZKTeco device request. ZKTeco devices do not speak
 * HMAC, so a device identifies itself by its serial number and — once bound —
 * by the communication key the server issued during the first handshake.
 *
 * Devices must be pre-registered (admin API/UI); they are never auto-created.
 * Ran after ResolveIntegrationHost, so the owning company's connection is
 * already active (plan §3.3/§3.4).
 */
class VerifyZktecoDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $serialNumber = trim((string) ($request->query('SN') ?? $request->input('SN', '')));

        if ($serialNumber === '') {
            return $this->reject();
        }

        $device = IntegrationDevice::query()
            ->where('definition_key', ZktecoProvider::DEFINITION_KEY)
            ->where('status', DeviceStatus::Active->value)
            ->where(function ($query) use ($serialNumber): void {
                $query->where('serial_number', $serialNumber)
                    ->orWhere('external_id', $serialNumber);
            })
            ->first();

        if ($device === null) {
            return $this->reject();
        }

        $config = (array) ($device->config ?? []);
        $adminKey = trim((string) ($config['comm_key'] ?? ''));
        $bound = ! empty($config['bound_at']);

        $presented = trim((string) (
            $request->query('key')
            ?? $request->query('KEY')
            ?? $request->query('pushcommkey')
            ?? ''
        ));

        // Verify with the authoritative key: an admin-provisioned push key when
        // set, otherwise the server-issued key once the device is bound. The
        // very first handshake (unbound, no admin key) bootstraps the binding.
        $expected = $adminKey !== ''
            ? $adminKey
            : ($bound ? (string) $device->secret_encrypted : '');

        if ($expected !== '' && ! hash_equals($expected, $presented)) {
            return $this->reject();
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        $request->attributes->set('zkteco_device', $device);
        $request->attributes->set('integration_device', $device);

        return $next($request);
    }

    private function reject(): Response
    {
        return response('FALSE', 401);
    }
}
