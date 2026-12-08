<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Services;

/**
 * HMAC-SHA256 signing for device ingest. The signed message is
 * `<device_id>.<timestamp>.<raw body>`; the server must hold the raw device
 * secret to verify (see plan §3.3/§3.7 — a hash cannot verify an HMAC).
 */
class SignatureService
{
    public function __construct(private readonly int $replayWindowSeconds = 300) {}

    public function sign(string $deviceId, string $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $this->canonical($deviceId, $timestamp, $body), $secret);
    }

    public function verify(string $deviceId, string $timestamp, string $body, string $secret, string $signature): bool
    {
        return hash_equals($this->sign($deviceId, $timestamp, $body, $secret), $signature);
    }

    /** True when the supplied timestamp is within the replay window of now. */
    public function withinReplayWindow(string $timestamp, ?int $windowSeconds = null): bool
    {
        if (! ctype_digit($timestamp)) {
            return false;
        }

        $window = $windowSeconds ?? $this->replayWindowSeconds;
        $time = (int) $timestamp;

        return abs(time() - $time) <= $window;
    }

    private function canonical(string $deviceId, string $timestamp, string $body): string
    {
        return $deviceId.'.'.$timestamp.'.'.$body;
    }
}
