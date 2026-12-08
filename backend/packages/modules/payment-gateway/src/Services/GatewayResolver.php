<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Services;

use Ibiz\Modules\PaymentGateway\Models\CentralPaymentGatewaySetting;
use Ibiz\Modules\PaymentGateway\Models\PaymentGatewaySetting;
use Illuminate\Support\Facades\Crypt;

/**
 * Resolves credential storage for a given realm and gateway key.
 */
class GatewayResolver
{
    /**
     * Resolve credentials for the given realm and gateway key.
     *
     * @return array<string, string> Decrypted credential key-value pairs.
     *
     * @throws \RuntimeException When no credentials are configured.
     */
    public function forRealm(string $realm, string $gatewayKey, ?int $companyId = null): array
    {
        if ($realm === 'tenant') {
            return $this->resolveCentralCredentials($gatewayKey);
        }

        if ($realm === 'company' && $companyId !== null) {
            return $this->resolveCompanyCredentials($gatewayKey, $companyId);
        }

        throw new \RuntimeException("Invalid realm: {$realm}");
    }

    /**
     * Resolve platform credentials (tenant-realm payments use platform's own keys).
     */
    private function resolveCentralCredentials(string $gatewayKey): array
    {
        $setting = CentralPaymentGatewaySetting::query()
            ->where('gateway_definition_key', $gatewayKey)
            ->where('is_active', true)
            ->first();

        if ($setting) {
            return Crypt::decrypt($setting->encrypted_credentials);
        }

        // Fallback to config
        $config = config("payment-gateway.central.{$gatewayKey}", []);

        if (empty($config)) {
            throw new \RuntimeException("No credentials configured for gateway [{$gatewayKey}] in tenant realm.");
        }

        return array_filter($config);
    }

    /**
     * Resolve per-company credentials (company-realm payments).
     */
    private function resolveCompanyCredentials(string $gatewayKey, int $companyId): array
    {
        $setting = PaymentGatewaySetting::query()
            ->where('company_id', $companyId)
            ->where('gateway_definition_key', $gatewayKey)
            ->where('is_active', true)
            ->first();

        if ($setting) {
            return Crypt::decrypt($setting->encrypted_credentials);
        }

        // Fallback to config
        $config = config("payment-gateway.central.{$gatewayKey}", []);

        if (empty($config)) {
            throw new \RuntimeException("No credentials configured for gateway [{$gatewayKey}] in company realm.");
        }

        return array_filter($config);
    }
}
