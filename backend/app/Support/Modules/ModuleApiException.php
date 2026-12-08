<?php

declare(strict_types=1);

namespace App\Support\Modules;

use RuntimeException;

/**
 * Thrown when the module API gateway cannot fulfil a cross-module call
 * (unknown module endpoint, HTTP error status, or missing auth context).
 */
class ModuleApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $payload  Decoded error body when available
     */
    public function __construct(
        string $message,
        public readonly int $status = 500,
        public readonly array $payload = [],
    ) {
        parent::__construct($message);
    }
}
