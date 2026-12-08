<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Services;

use Ibiz\Modules\Notifications\Contracts\SmsProvider;
use Ibiz\Modules\Notifications\Models\NtfSmsSetting;
use Ibiz\Modules\Notifications\Sms\Providers\LogSmsProvider;
use Ibiz\Modules\Notifications\Sms\Providers\SparrowSmsProvider;
use Ibiz\Modules\Notifications\Sms\Providers\TwilioSmsProvider;
use Illuminate\Support\Facades\Schema;

/**
 * The SMS provider registry. Providers are factory-built from the company's
 * `ntf_sms_settings` row (falling back to `config('notifications.sms.default')`).
 * A new provider is a factory registration — mirror of the payment-gateway
 * gateway registry.
 */
final class SmsProviderRegistry
{
    /** @var array<string, callable(array<string, mixed>): SmsProvider> */
    private array $factories = [];

    /**
     * @param  array<string, mixed>  $config  config('notifications.sms')
     */
    public function __construct(private readonly array $config)
    {
        $this->register('log', static fn (array $c): SmsProvider => new LogSmsProvider);
        $this->register('sparrow', static fn (array $c): SmsProvider => new SparrowSmsProvider($c));
        $this->register('twilio', static fn (array $c): SmsProvider => new TwilioSmsProvider($c));
    }

    /**
     * @param  callable(array<string, mixed>): SmsProvider  $factory
     */
    public function register(string $key, callable $factory): void
    {
        $this->factories[$key] = $factory;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function make(string $key, array $config = []): ?SmsProvider
    {
        $factory = $this->factories[$key] ?? null;

        return $factory ? $factory($config) : null;
    }

    /**
     * Resolve the active provider for the current company context.
     */
    public function resolve(): SmsProvider
    {
        $setting = $this->setting();

        $key = $setting?->provider ?: ($this->config['default'] ?? 'log');
        $config = array_merge(
            (array) ($this->config['providers'][$key] ?? []),
            (array) ($setting?->credentials ?? []),
            ['from' => $setting?->sender_id],
        );

        return $this->make($key, $config) ?? new LogSmsProvider;
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->factories);
    }

    private function setting(): ?NtfSmsSetting
    {
        try {
            if (! Schema::connection('company')->hasTable('ntf_sms_settings')) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return NtfSmsSetting::query()->where('is_active', true)->latest('id')->first();
    }
}
