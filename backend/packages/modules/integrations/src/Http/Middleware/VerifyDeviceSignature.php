<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Middleware;

use Closure;
use Ibiz\Modules\Integrations\Enums\DeviceStatus;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Services\SignatureService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates an inbound device by HMAC-SHA256 over
 * `<device_id>.<timestamp>.<raw body>`. The device must already be registered
 * in the resolved company's database and active — never auto-created. Ran after
 * ResolveIntegrationHost, so the company connection is active (plan §3.3/§6.4).
 */
class VerifyDeviceSignature
{
    public function __construct(private readonly SignatureService $signature) {}

    public function handle(Request $request, Closure $next): Response
    {
        $deviceId = (string) $request->header('X-Device-Id', '');
        $timestamp = (string) $request->header('X-Timestamp', '');
        $signature = (string) $request->header('X-Signature', '');

        if ($deviceId === '' || $timestamp === '' || $signature === '') {
            return $this->reject('Missing device credentials.');
        }

        if (! $this->signature->withinReplayWindow($timestamp)) {
            return $this->reject('Stale or invalid timestamp.');
        }

        $device = IntegrationDevice::query()
            ->whereKey($deviceId)
            ->where('status', DeviceStatus::Active->value)
            ->first();

        if ($device === null) {
            return $this->reject('Unknown or inactive device.');
        }

        $secret = (string) $device->secret_encrypted;

        if ($secret === '' || ! $this->signature->verify((string) $device->id, $timestamp, $request->getContent(), $secret, $signature)) {
            return $this->reject('Invalid signature.');
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        $request->attributes->set('integration_device', $device);

        return $next($request);
    }

    private function reject(string $message): Response
    {
        return response()->json(['message' => $message], 401);
    }
}
