<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Notifications\Channels\InAppChannel;
use Ibiz\Modules\Notifications\Channels\LogChannel;
use Ibiz\Modules\Notifications\Channels\MailChannel;
use Ibiz\Modules\Notifications\Channels\PushChannel;
use Ibiz\Modules\Notifications\Channels\SmsChannel;
use Ibiz\Modules\Notifications\Channels\WebhookChannel;
use Ibiz\Modules\Notifications\Push\PushProviderRegistry;
use Ibiz\Modules\Notifications\Services\CompanySmtpConfigurator;
use Ibiz\Modules\Notifications\Services\NotificationChannelRegistry;
use Ibiz\Modules\Notifications\Services\SmsProviderRegistry;
use Ibiz\Modules\Notifications\Webhook\WebhookSenderRegistry;
use Symfony\Component\Yaml\Yaml;

class NotificationsServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'notifications';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // No reference data; the type catalog is code-defined.
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/notifications.php', 'notifications');

        $this->app->singleton(NotificationChannelRegistry::class);
        $this->app->singleton(
            SmsProviderRegistry::class,
            fn () => new SmsProviderRegistry((array) config('notifications.sms', [])),
        );
        $this->app->singleton(
            PushProviderRegistry::class,
            fn () => new PushProviderRegistry((array) config('notifications.push', [])),
        );
        $this->app->singleton(
            WebhookSenderRegistry::class,
            fn () => new WebhookSenderRegistry((array) config('notifications.webhook', [])),
        );
        $this->app->singleton(CompanySmtpConfigurator::class);
    }

    public function boot(): void
    {
        parent::boot();

        $registry = $this->app->make(NotificationChannelRegistry::class);
        $registry->register(new InAppChannel);
        $registry->register(new MailChannel($this->app->make(CompanySmtpConfigurator::class)));
        $registry->register(new SmsChannel($this->app->make(SmsProviderRegistry::class)));
        $registry->register(new PushChannel($this->app->make(PushProviderRegistry::class)));
        $registry->register(new WebhookChannel($this->app->make(WebhookSenderRegistry::class)));

        // Placeholder transports for channels without a wired provider yet.
        foreach (['whatsapp'] as $key) {
            $registry->register(new LogChannel($key));
        }
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    private function parseManifest(): array
    {
        $file = $this->moduleBasePath().'/payloads/module.yaml';
        $raw = (string) file_get_contents($file);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        return Yaml::parse($raw) ?? [];
    }
}
