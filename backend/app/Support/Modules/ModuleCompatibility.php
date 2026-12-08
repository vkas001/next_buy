<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\AppModule;

/**
 * Version-drift and signature-compatibility checks (Phase 6).
 *
 * Compares a module's declared min_kernel_version / min_app_version against
 * the running shell version, and optionally verifies an Ed25519 signature
 * over the module's integrity hash using a platform public key.
 */
class ModuleCompatibility
{
    /**
     * The current kernel version of the iBIZ OS shell.
     * Update this when the shell ships a breaking change.
     */
    public const KERNEL_VERSION = '2.0.0';

    /**
     * Check whether a module is compatible with the current kernel.
     *
     * Returns null when compatible, or an error message string when not.
     */
    public static function check(AppModule $module): ?string
    {
        $kernel = self::KERNEL_VERSION;

        if ($module->min_kernel_version && ! self::satisfies($kernel, $module->min_kernel_version)) {
            return "Module [{$module->key}] requires kernel v{$module->min_kernel_version}+, current v{$kernel}.";
        }

        if ($module->min_app_version && ! self::satisfies($kernel, $module->min_app_version)) {
            return "Module [{$module->key}] requires shell v{$module->min_app_version}+, current v{$kernel}.";
        }

        return null;
    }

    /**
     * Verify an Ed25519 signature over a module's integrity hash.
     *
     * The platform public key is read from config('modules.signing_public_key').
     * When no public key is configured, verification is skipped (optional).
     *
     * @param  non-empty-string  $integrity  SRI hash (e.g. "sha384-...")
     * @param  string  $signature  Hexadecimal Ed25519 signature
     * @return bool True when the signature validates or no key is configured
     */
    public static function verifySignature(string $integrity, string $signature): bool
    {
        $publicKey = config('modules.signing_public_key');

        if (! $publicKey) {
            // No platform key configured — skip verification (optional).
            return true;
        }

        if (! extension_loaded('sodium')) {
            return true;
        }

        $rawKey = sodium_hex2bin($publicKey);
        $rawSignature = sodium_hex2bin($signature);

        return sodium_crypto_sign_verify_detached($rawSignature, $integrity, $rawKey);
    }

    /**
     * Semver-compatible "satisfies" check: $actual >= $required.
     */
    private static function satisfies(string $actual, string $required): bool
    {
        return version_compare($actual, $required, '>=');
    }
}
