<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Services;

use Ibiz\Modules\PaymentGateway\Contracts\PaymentGateway;
use Ibiz\Modules\PaymentGateway\Gateways\Protocol\ApiRedirectGateway;
use Ibiz\Modules\PaymentGateway\Gateways\Protocol\HmacFormPostGateway;
use Ibiz\Modules\PaymentGateway\Gateways\Protocol\ManualGateway;
use Ibiz\Modules\PaymentGateway\Gateways\Protocol\RsaFormPostGateway;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;

/**
 * Resolves a GatewayDefinition row into a protocol handler instance.
 */
class GatewayRegistry
{
    private array $handlers = [];

    public function __construct(
        private readonly SignatureService $signatureService,
    ) {}

    /**
     * Get the protocol handler for a given gateway definition.
     */
    public function resolve(GatewayDefinition $definition, array $credentials): PaymentGateway
    {
        $key = $definition->key;

        if (isset($this->handlers[$key])) {
            return $this->handlers[$key];
        }

        $handler = $this->createHandler($definition, $credentials);
        $this->handlers[$key] = $handler;

        return $handler;
    }

    private function createHandler(GatewayDefinition $definition, array $credentials): PaymentGateway
    {
        return match ($definition->protocol) {
            'manual' => new ManualGateway,
            'api_redirect' => new ApiRedirectGateway($definition, $credentials, $this->signatureService),
            'hmac_form_post' => new HmacFormPostGateway($definition, $credentials, $this->signatureService),
            'rsa_form_post' => new RsaFormPostGateway($definition, $credentials, $this->signatureService),
            default => throw new \InvalidArgumentException("Unsupported gateway protocol: {$definition->protocol}"),
        };
    }
}
