<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Notifications\Models\NtfDelivery;
use Ibiz\Modules\Notifications\Models\NtfDeviceToken;
use Ibiz\Modules\Notifications\Models\NtfSmtpSetting;
use Ibiz\Modules\Notifications\Models\NtfWebhookSetting;
use Ibiz\Modules\Notifications\Push\PushProviderRegistry;
use Ibiz\Modules\Notifications\Services\CompanySmtpConfigurator;
use Ibiz\Modules\Notifications\Services\NotificationChannelRegistry;
use Ibiz\Modules\Notifications\Services\NotificationDispatcher;
use Ibiz\Modules\Notifications\Webhook\WebhookSenderRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Notifications\InteractsWithNotificationsCompany;
use Tests\TenantTestCase;

/**
 * D12 — push, webhook and per-company SMTP channels: provider registries,
 * delivery, HMAC signing, encrypted settings and dispatcher fan-out.
 */
class NotificationsChannelsTest extends TenantTestCase
{
    use InteractsWithNotificationsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installNotificationsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->grantNotificationChannelPermissions();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_channel_registry_exposes_push_and_webhook(): void
    {
        $channels = app(NotificationChannelRegistry::class);
        $push = app(PushProviderRegistry::class);
        $webhook = app(WebhookSenderRegistry::class);

        $this->assertTrue($channels->has('push'));
        $this->assertTrue($channels->has('webhook'));

        $this->assertContains('log', $push->keys());
        $this->assertContains('fcm', $push->keys());
        $this->assertContains('apns', $push->keys());
        $this->assertContains('http', $webhook->keys());
    }

    public function test_push_channel_delivers_through_the_log_provider(): void
    {
        $this->withinCompany(function (): void {
            NtfDeviceToken::query()->create([
                'user_id' => $this->managementUser->id,
                'platform' => 'android',
                'device_token' => 'fcm-token-abc',
                'is_active' => true,
            ]);

            app(NotificationDispatcher::class)->dispatch('operational.low_stock', [
                'title' => 'Low stock',
                'body' => 'Item X is below reorder level',
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'data' => ['entity' => 'item', 'id' => 9],
                'channels' => ['push'],
            ]);

            $delivery = NtfDelivery::query()->where('channel', 'push')->firstOrFail();
            $this->assertSame('sent', $delivery->status);
            $this->assertSame('log', $delivery->provider);
        });
    }

    public function test_push_channel_skips_when_no_device_tokens(): void
    {
        $this->withinCompany(function (): void {
            app(NotificationDispatcher::class)->dispatch('operational.low_stock', [
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'channels' => ['push'],
            ]);

            $delivery = NtfDelivery::query()->where('channel', 'push')->firstOrFail();
            $this->assertSame('skipped', $delivery->status);
            $this->assertSame('No active device tokens.', $delivery->error);
        });
    }

    public function test_webhook_channel_posts_a_signed_payload(): void
    {
        Http::fake([
            'https://hooks.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->withinCompany(function (): void {
            NtfWebhookSetting::query()->create([
                'url' => 'https://hooks.test/endpoint',
                'secret' => 'top-secret',
                'is_active' => true,
            ]);

            app(NotificationDispatcher::class)->dispatch('invoice.status_changed', [
                'title' => 'Invoice posted',
                'body' => 'Invoice #42 was posted',
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'data' => ['entity' => 'invoice', 'id' => 42],
                'channels' => ['webhook'],
            ]);

            $delivery = NtfDelivery::query()->where('channel', 'webhook')->firstOrFail();
            $this->assertSame('sent', $delivery->status);
            $this->assertSame('http', $delivery->provider);
        });

        Http::assertSent(function ($request): bool {
            $body = $request->body();
            $expected = 'sha256='.hash_hmac('sha256', $body, 'top-secret');

            return $request->url() === 'https://hooks.test/endpoint'
                && $request->hasHeader('X-iBIZ-Event', 'invoice.status_changed')
                && ($request->header('X-iBIZ-Signature')[0] ?? null) === $expected
                && ($request['event'] ?? null) === 'invoice.status_changed'
                && ($request['data']['id'] ?? null) === 42;
        });
    }

    public function test_webhook_channel_skips_without_a_setting(): void
    {
        $this->withinCompany(function (): void {
            app(NotificationDispatcher::class)->dispatch('invoice.status_changed', [
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'channels' => ['webhook'],
            ]);

            $delivery = NtfDelivery::query()->where('channel', 'webhook')->firstOrFail();
            $this->assertSame('skipped', $delivery->status);
        });
    }

    public function test_dispatcher_fans_out_to_push_and_webhook(): void
    {
        Http::fake([
            'https://hooks.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->withinCompany(function (): void {
            NtfDeviceToken::query()->create([
                'user_id' => $this->managementUser->id,
                'platform' => 'android',
                'device_token' => 'fcm-token-xyz',
                'is_active' => true,
            ]);
            NtfWebhookSetting::query()->create([
                'url' => 'https://hooks.test/endpoint',
                'secret' => 'top-secret',
                'is_active' => true,
            ]);

            app(NotificationDispatcher::class)->dispatch('invoice.status_changed', [
                'title' => 'Invoice posted',
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'data' => ['entity' => 'invoice', 'id' => 7],
                'channels' => ['push', 'webhook'],
            ]);

            $deliveries = NtfDelivery::query()->whereIn('channel', ['push', 'webhook'])->get();
            $this->assertCount(2, $deliveries);
            $this->assertSame(0, $deliveries->where('status', '!=', 'sent')->count());
            $this->assertEqualsCanonicalizing(['push', 'webhook'], $deliveries->pluck('channel')->all());
        });
    }

    public function test_push_settings_are_stored_encrypted_and_never_returned(): void
    {
        $this->authCompany()->putJson('/api/company/notifications/push-settings', [
            'provider' => 'fcm',
            'credentials' => ['server_key' => 'fcm-secret-key'],
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.provider', 'fcm');

        $this->withinCompany(function (): void {
            $raw = (string) DB::connection('company')->table('ntf_push_settings')->value('credentials');
            $this->assertStringNotContainsString('fcm-secret-key', $raw);
        });

        $show = $this->authCompany()->getJson('/api/company/notifications/push-settings');
        $show->assertOk()->assertJsonPath('data.has_credentials', true);
        $this->assertArrayNotHasKey('credentials', $show->json('data'));
    }

    public function test_webhook_secret_is_stored_encrypted_and_never_returned(): void
    {
        $this->authCompany()->putJson('/api/company/notifications/webhook-settings', [
            'url' => 'https://hooks.test/endpoint',
            'secret' => 'webhook-shared-secret',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.url', 'https://hooks.test/endpoint');

        $this->withinCompany(function (): void {
            $raw = (string) DB::connection('company')->table('ntf_webhook_settings')->value('secret');
            $this->assertStringNotContainsString('webhook-shared-secret', $raw);
        });

        $show = $this->authCompany()->getJson('/api/company/notifications/webhook-settings');
        $show->assertOk()->assertJsonPath('data.has_secret', true);
        $this->assertArrayNotHasKey('secret', $show->json('data'));
    }

    public function test_smtp_settings_are_stored_encrypted_and_never_returned(): void
    {
        $this->authCompany()->putJson('/api/company/notifications/smtp-settings', [
            'host' => 'smtp.example.com',
            'port' => 587,
            'username' => 'mailer',
            'password' => 'smtp-secret-pass',
            'encryption' => 'tls',
            'from_address' => 'no-reply@example.com',
            'from_name' => 'iBIZ',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.host', 'smtp.example.com');

        $this->withinCompany(function (): void {
            $raw = (string) DB::connection('company')->table('ntf_smtp_settings')->value('password');
            $this->assertStringNotContainsString('smtp-secret-pass', $raw);
        });

        $show = $this->authCompany()->getJson('/api/company/notifications/smtp-settings');
        $show->assertOk()->assertJsonPath('data.has_password', true);
        $this->assertArrayNotHasKey('password', $show->json('data'));
    }

    public function test_company_smtp_configurator_builds_a_runtime_mailer(): void
    {
        $this->withinCompany(function (): void {
            NtfSmtpSetting::query()->create([
                'host' => 'smtp.example.com',
                'port' => 465,
                'username' => 'mailer',
                'password' => 'smtp-secret-pass',
                'encryption' => 'ssl',
                'from_address' => 'no-reply@example.com',
                'from_name' => 'iBIZ',
                'is_active' => true,
            ]);

            $mailer = app(CompanySmtpConfigurator::class)->configure();

            $this->assertSame('company_smtp', $mailer);
            $this->assertSame('smtp.example.com', config('mail.mailers.company_smtp.host'));
            $this->assertSame('smtps', config('mail.mailers.company_smtp.scheme'));
            $this->assertSame('no-reply@example.com', config('mail.from.address'));
        });
    }

    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
