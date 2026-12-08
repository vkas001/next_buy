<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Services;

/**
 * Generates opaque device secrets and their display-only prefixes.
 */
class CredentialVault
{
    public function generateDeviceSecret(): string
    {
        return bin2hex(random_bytes(24));
    }

    /** A short, non-secret prefix shown in the UI to identify a device key. */
    public function keyPrefix(string $secret): string
    {
        return substr($secret, 0, 8);
    }
}
