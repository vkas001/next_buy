<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Services;

use Ibiz\Modules\PaymentGateway\Exceptions\SignatureInvalidException;

/**
 * Handles HMAC-SHA256 and RSA SHA256withRSA signatures for payment gateways.
 */
class SignatureService
{
    /**
     * Generate an HMAC-SHA256 signature.
     *
     * @param  array<string, string>  $fields  Key-value pairs to sign.
     * @param  string  $secret  HMAC secret key.
     * @param  string  $inputFormat  'sorted_concat' | 'comma_separated' | 'json'
     * @return string Base64-encoded signature.
     */
    public function signHmacSha256(array $fields, string $secret, string $inputFormat = 'sorted_concat'): string
    {
        $message = match ($inputFormat) {
            'sorted_concat' => $this->buildSortedConcat($fields),
            'comma_separated' => $this->buildCommaSeparated($fields),
            'json' => json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            default => throw new \InvalidArgumentException("Unsupported input format: {$inputFormat}"),
        };

        return base64_encode(hash_hmac('sha256', $message, $secret, true));
    }

    /**
     * Verify an HMAC-SHA256 signature.
     *
     * @throws SignatureInvalidException
     */
    public function verifyHmacSha256(array $fields, string $secret, string $expectedSignature, string $inputFormat = 'sorted_concat'): void
    {
        $computed = $this->signHmacSha256($fields, $secret, $inputFormat);

        if (! hash_equals($computed, $expectedSignature)) {
            throw new SignatureInvalidException('HMAC signature mismatch');
        }
    }

    /**
     * Create an RSA SHA256withRSA signature using a PFX certificate.
     *
     * @param  string  $message  The message string to sign.
     * @param  string  $pfxPath  Path to the PFX certificate file.
     * @param  string  $pfxPassword  Password for the PFX file.
     * @return string Base64-encoded signature.
     */
    public function signRsaSha256(string $message, string $pfxPath, string $pfxPassword): string
    {
        if (! file_exists($pfxPath)) {
            throw new \RuntimeException("PFX certificate not found: {$pfxPath}");
        }

        $pkcs12 = file_get_contents($pfxPath);
        if ($pkcs12 === false) {
            throw new \RuntimeException("Failed to read PFX certificate: {$pfxPath}");
        }

        if (! openssl_pkcs12_read($pkcs12, $certs, $pfxPassword)) {
            throw new \RuntimeException('Failed to parse PFX certificate: '.openssl_error_string());
        }

        $privateKey = openssl_get_privatekey($certs['pkey'] ?? '');
        if ($privateKey === false) {
            throw new \RuntimeException('Failed to extract private key from PFX: '.openssl_error_string());
        }

        $signature = '';
        if (! openssl_sign($message, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('RSA signing failed: '.openssl_error_string());
        }

        return base64_encode($signature);
    }

    /**
     * Build a sorted key=value&key=value... string (alphabetical by key).
     *
     * @param  array<string, string>  $fields
     */
    public function buildSortedConcat(array $fields): string
    {
        ksort($fields);
        $parts = [];
        foreach ($fields as $key => $value) {
            $parts[] = "{$key}={$value}";
        }

        return implode('&', $parts);
    }

    /**
     * Build a comma-separated values string in the given field order.
     *
     * @param  array<string, string>  $fields  Key-value pairs.
     * @param  array<string>  $fieldOrder  The order of fields expected.
     */
    public function buildCommaSeparated(array $fields, array $fieldOrder = []): string
    {
        $values = [];
        $keys = $fieldOrder !== [] ? $fieldOrder : array_keys($fields);

        foreach ($keys as $key) {
            $values[] = $fields[$key] ?? '';
        }

        return implode(',', $values);
    }

    /**
     * Convert amount from paisa to decimal rupees (e.g., 1000 → "10.00").
     *
     * Exact integer math only — never binary float (R58).
     */
    public function paisaToRupees(int $paisa, int $divisor = 100): string
    {
        $divisor = max(1, $divisor);
        $negative = $paisa < 0;

        // value at 2 decimal places, rounded half-up from the scaled amount
        $units = $this->divideHalfUp(abs($paisa) * 100, $divisor);
        $formatted = intdiv($units, 100).'.'.str_pad((string) ($units % 100), 2, '0', STR_PAD_LEFT);

        return $negative ? '-'.$formatted : $formatted;
    }

    /**
     * Convert decimal rupees to paisa (e.g., "10.00" → 1000).
     *
     * Exact integer math on the decimal string — never binary float (R58).
     */
    public function rupeesToPaisa(string|int|float $rupees, int $divisor = 100): int
    {
        $string = $this->normalizeDecimalAmount($rupees);
        $negative = str_starts_with($string, '-');
        $string = ltrim($string, '-');
        [$whole, $fraction] = array_pad(explode('.', $string, 2), 2, '');
        $scale = strlen($fraction);
        $numerator = ((int) $whole) * (10 ** $scale) + (int) ($fraction === '' ? '0' : $fraction);

        $scaled = $this->divideHalfUp($numerator * max(1, $divisor), 10 ** $scale);

        return $negative ? -$scaled : $scaled;
    }

    /**
     * Emit a scaled (minor-unit) amount in the gateway's declared unit.
     *
     * `amount_divisor` = 1 means the gateway speaks the raw minor-unit integer
     * (Khalti paisa); a larger divisor means decimal major units (eSewa rupees).
     */
    public function formatGatewayAmount(int $scaled, int $divisor = 1): string
    {
        if ($divisor <= 1) {
            return (string) $scaled;
        }

        return $this->paisaToRupees($scaled, $divisor);
    }

    /**
     * Parse a gateway-reported amount back into scaled (minor) units.
     *
     * Symmetric counterpart of {@see formatGatewayAmount()}.
     */
    public function parseGatewayAmount(string|int|float|null $amount, int $divisor = 1): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        if ($divisor <= 1) {
            return (int) $amount;
        }

        return $this->rupeesToPaisa($amount, $divisor);
    }

    /**
     * Parse a decimal amount string exactly (no binary floats).
     */
    private function normalizeDecimalAmount(string|int|float $amount): string
    {
        if (is_float($amount)) {
            // Gateway JSON may return a number; render the shortest decimal.
            $amount = rtrim(rtrim(sprintf('%.10F', $amount), '0'), '.');
        }

        $string = trim((string) $amount);

        if ($string === '' || $string === '-' || preg_match('/^-?\d+(\.\d+)?$/', $string) !== 1) {
            throw new \InvalidArgumentException("Invalid gateway money amount [{$string}].");
        }

        return $string;
    }

    /**
     * Integer division rounded half-up (magnitude-aware, sign-preserving).
     */
    private function divideHalfUp(int $numerator, int $denominator): int
    {
        if ($denominator === 0) {
            throw new \InvalidArgumentException('Cannot divide money by zero.');
        }

        $negative = ($numerator < 0) !== ($denominator < 0);
        $numerator = abs($numerator);
        $denominator = abs($denominator);

        $quotient = intdiv($numerator, $denominator);

        if (($numerator % $denominator) * 2 >= $denominator) {
            $quotient++;
        }

        return $negative ? -$quotient : $quotient;
    }
}
