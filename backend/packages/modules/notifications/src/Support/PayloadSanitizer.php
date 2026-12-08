<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * Strips credential-shaped keys from a notification payload before it is stored
 * or fanned out (R8 — no secret leakage). Recursive over arrays.
 */
final class PayloadSanitizer
{
    /** @var array<int, string> */
    private const SENSITIVE = ['password', 'token', 'secret', 'credential', 'authorization', 'api_key', 'apikey', 'private_key'];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function sanitize(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::sanitize($value) : $value;
        }

        return $clean;
    }

    private static function isSensitive(string $key): bool
    {
        $lower = strtolower($key);

        foreach (self::SENSITIVE as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }
}
