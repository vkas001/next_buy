<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Push;

use Ibiz\Modules\Notifications\Contracts\PushProvider;
use Ibiz\Modules\Notifications\Models\NtfPushSetting;
use Ibiz\Modules\Notifications\Push\Providers\ApnsPushProvider;
use Ibiz\Modules\Notifications\Push\Providers\FcmPushProvider;
use Ibiz\Modules\Notifications\Push\Providers\LogPushProvider;
use Illuminate\Support\Facades\Schema;

/**
 * The push provider registry. Providers are factory-built from the company's
 * `ntf_push_settings` row (falling back to `config('notifications.push.default')`).
 * A new provider is a factory registration — mirror of the SMS provider registry.
 */
final class PushProviderRegistry
{
    /** @var array<string, callable(array<string, mixed>): PushProvider> */
    private array $factories = [];

    /**
     * @param  array<string, mixed>  $config  config('notifications.push')
     */
    public function __construct(private readonly array $config)
    {
        $this->register('log', static fn (array $c): PushProvider => new LogPushProvider);
        $this->register('fcm', static fn (array $c): PushProvider => new FcmPushProvider($c));
        $this->register('apns', static fn (array $c): PushProvider => new ApnsPushProvider($c));
    }

    /**
     * @param  callable(array<string, mixed>): PushProvider  $factory
     */
    public function register(string $key, callable $factory): void
    {
        $this->factories[$key] = $factory;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function make(string $key, array $config = []): ?PushProvider
    {
        $factory = $this->factories[$key] ?? null;

        return $factory ? $factory($config) : null;
    }

    /**
     * Resolve the active provider for the current company context.
     */
    public function resolve(): PushProvider
    {
        $setting = $this->setting();

        $key = $setting?->provider ?: ($this->config['default'] ?? 'log');
        $config = array_merge(
            (array) ($this->config['providers'][$key] ?? []),
            (array) ($setting?->credentials ?? []),
        );

        return $this->make($key, $config) ?? new LogPushProvider;
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->factories);
    }

    private function setting(): ?NtfPushSetting
    {
        try {
            if (! Schema::connection('company')->hasTable('ntf_push_settings')) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return NtfPushSetting::query()->where('is_active', true)->latest('id')->first();
    }
}
