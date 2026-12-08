<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Services;

use Ibiz\Modules\Notifications\Models\NtfSmtpSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Builds a runtime Laravel mailer from the company's `ntf_smtp_settings` row.
 * Returns null (and the caller falls back to platform SMTP) when no active row
 * exists. The password is decrypted by the model cast and never logged (R8).
 */
final class CompanySmtpConfigurator
{
    public const MAILER = 'company_smtp';

    /**
     * Register the runtime mailer and return its name, or null to use the
     * platform default.
     */
    public function configure(): ?string
    {
        $setting = $this->setting();

        if ($setting === null || (string) $setting->host === '') {
            return null;
        }

        $port = (int) ($setting->port ?: 587);

        config(['mail.mailers.'.self::MAILER => [
            'transport' => 'smtp',
            'host' => $setting->host,
            'port' => $port,
            'username' => $setting->username,
            'password' => $setting->password,
            'scheme' => $this->scheme($setting->encryption, $port),
            'timeout' => null,
        ]]);

        if ((string) $setting->from_address !== '') {
            config(['mail.from.address' => $setting->from_address]);
        }

        if ((string) $setting->from_name !== '') {
            config(['mail.from.name' => $setting->from_name]);
        }

        // Drop any cached mailer built before this config took effect.
        Mail::forgetMailers();

        return self::MAILER;
    }

    private function scheme(?string $encryption, int $port): string
    {
        return match (strtolower((string) $encryption)) {
            'ssl', 'smtps' => 'smtps',
            'tls', 'starttls', 'smtp' => 'smtp',
            default => $port === 465 ? 'smtps' : 'smtp',
        };
    }

    private function setting(): ?NtfSmtpSetting
    {
        try {
            if (! Schema::connection('company')->hasTable('ntf_smtp_settings')) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return NtfSmtpSetting::query()->where('is_active', true)->latest('id')->first();
    }
}
