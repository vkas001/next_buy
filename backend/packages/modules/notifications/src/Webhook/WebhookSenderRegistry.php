<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Webhook;

use Ibiz\Modules\Notifications\Contracts\WebhookSender;
use Ibiz\Modules\Notifications\Models\NtfWebhookSetting;
use Ibiz\Modules\Notifications\Webhook\Providers\HttpWebhookSender;
use Illuminate\Support\Facades\Schema;

/**
 * The webhook sender registry. Senders are factory-built from the company's
 * `ntf_webhook_settings` row (URL + encrypted secret). A new sender is a factory
 * registration — mirror of the SMS provider registry.
 */
final class WebhookSenderRegistry
{
    /** @var array<string, callable(array<string, mixed>): WebhookSender> */
    private array $factories = [];

    /**
     * @param  array<string, mixed>  $config  config('notifications.webhook')
     */
    public function __construct(private readonly array $config)
    {
        $this->register('http', static fn (array $c): WebhookSender => new HttpWebhookSender($c));
    }

    /**
     * @param  callable(array<string, mixed>): WebhookSender  $factory
     */
    public function register(string $key, callable $factory): void
    {
        $this->factories[$key] = $factory;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function make(string $key, array $config = []): ?WebhookSender
    {
        $factory = $this->factories[$key] ?? null;

        return $factory ? $factory($config) : null;
    }

    /**
     * Resolve the active sender for the current company context, or null when no
     * endpoint is configured (the channel then skips instead of failing).
     */
    public function resolve(): ?WebhookSender
    {
        $setting = $this->setting();

        if ($setting === null || (string) $setting->url === '') {
            return null;
        }

        $key = (string) ($this->config['default'] ?? 'http');
        $config = array_merge(
            (array) ($this->config['providers'][$key] ?? []),
            ['url' => $setting->url, 'secret' => $setting->secret],
        );

        return $this->make($key, $config);
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->factories);
    }

    private function setting(): ?NtfWebhookSetting
    {
        try {
            if (! Schema::connection('company')->hasTable('ntf_webhook_settings')) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return NtfWebhookSetting::query()->where('is_active', true)->latest('id')->first();
    }
}
