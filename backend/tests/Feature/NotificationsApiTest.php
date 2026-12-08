<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Notifications\Models\NtfDelivery;
use Ibiz\Modules\Notifications\Models\NtfDeviceToken;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Models\NtfSetting;
use Ibiz\Modules\Notifications\Services\NotificationChannelRegistry;
use Ibiz\Modules\Notifications\Services\NotificationDispatcher;
use Ibiz\Modules\Notifications\Services\SmsProviderRegistry;
use Ibiz\Modules\Notifications\Sms\Providers\LogSmsProvider;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Notifications\InteractsWithNotificationsCompany;
use Tests\TenantTestCase;

/**
 * D12 — notifications & delivery provider framework: dispatch/catalog,
 * sanitization, dedupe, opt-out, feed API, push tokens.
 */
class NotificationsApiTest extends TenantTestCase
{
    use InteractsWithNotificationsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installNotificationsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_channel_registry_exposes_the_builtin_providers(): void
    {
        $registry = app(NotificationChannelRegistry::class);

        $this->assertTrue($registry->has('in_app'));
        $this->assertTrue($registry->has('mail'));
        $this->assertTrue($registry->has('sms'));
        $this->assertTrue($registry->has('push'));
    }

    public function test_dispatch_creates_a_notification_and_delivery_log(): void
    {
        $this->withinCompany(function (): void {
            $notification = app(NotificationDispatcher::class)->dispatch('operational.low_stock', [
                'title' => 'Low stock',
                'body' => 'Item X is below reorder level',
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'data' => ['item_id' => 7],
            ]);

            $this->assertNotNull($notification);
            $this->assertSame('operational', $notification->category);
            $this->assertSame(1, NtfNotification::query()->count());

            $delivery = NtfDelivery::query()->where('channel', 'in_app')->firstOrFail();
            $this->assertSame('sent', $delivery->status);
        });
    }

    public function test_payloads_are_sanitized_of_secrets(): void
    {
        $this->withinCompany(function (): void {
            $notification = app(NotificationDispatcher::class)->dispatch('operational.sync_conflict', [
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'data' => ['entity' => 'item', 'api_token' => 'super-secret', 'password' => 'p@ss'],
            ]);

            $data = $notification->data;
            $this->assertSame('item', $data['entity']);
            $this->assertArrayNotHasKey('api_token', $data);
            $this->assertArrayNotHasKey('password', $data);
        });
    }

    public function test_security_notifications_dedupe_within_the_window(): void
    {
        $this->withinCompany(function (): void {
            $dispatcher = app(NotificationDispatcher::class);

            $first = $dispatcher->dispatch('security.failed_login', [
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
            ]);
            $second = $dispatcher->dispatch('security.failed_login', [
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
            ]);

            $this->assertNotNull($first);
            $this->assertNull($second);
            $this->assertSame(1, NtfNotification::query()->count());
        });
    }

    public function test_opt_out_skips_a_channel(): void
    {
        $this->withinCompany(function (): void {
            NtfSetting::query()->create([
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'category' => 'operational',
                'channel' => 'in_app',
                'enabled' => true,
            ]);
            // Disable mail for admin notifications.
            NtfSetting::query()->create([
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'category' => 'admin',
                'channel' => 'mail',
                'enabled' => false,
            ]);

            app(NotificationDispatcher::class)->dispatch('admin.fiscal_year_changed', [
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'data' => ['email' => 'someone@example.com'],
            ]);

            $mail = NtfDelivery::query()->where('channel', 'mail')->firstOrFail();
            $this->assertSame('skipped', $mail->status);
        });
    }

    public function test_feed_api_lists_and_marks_read(): void
    {
        $this->withinCompany(function (): void {
            app(NotificationDispatcher::class)->dispatch('operational.pending_result', [
                'title' => 'Pending',
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
            ]);
        });

        $list = $this->authCompany()->getJson('/api/company/notifications');
        $list->assertOk();
        $this->assertSame(1, $list->json('unread'));

        $id = $list->json('data.0.id');

        $this->authCompany()->postJson("/api/company/notifications/{$id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->authCompany()->postJson('/api/company/notifications/read-all')->assertOk();
    }

    public function test_device_token_register_and_unregister(): void
    {
        $this->authCompany()->postJson('/api/company/notifications/device-tokens', [
            'device_token' => 'fcm-abc-123',
            'platform' => 'android',
            'device_name' => 'Terminal 1',
        ])->assertCreated();

        $this->withinCompany(function (): void {
            $this->assertSame(1, NtfDeviceToken::query()->where('is_active', true)->count());
        });

        $this->authCompany()->postJson('/api/company/notifications/device-tokens/unregister', [
            'device_token' => 'fcm-abc-123',
        ])->assertOk();

        $this->withinCompany(function (): void {
            $this->assertSame(0, NtfDeviceToken::query()->where('is_active', true)->count());
        });
    }

    public function test_routes_are_registered_under_the_notifications_prefix(): void
    {
        $this->assertNotEquals(404, $this->getJson('/api/company/notifications')->getStatusCode());
    }

    public function test_sms_provider_registry_lists_and_resolves_providers(): void
    {
        $registry = app(SmsProviderRegistry::class);

        $this->assertContains('log', $registry->keys());
        $this->assertContains('sparrow', $registry->keys());
        $this->assertContains('twilio', $registry->keys());
        $this->assertInstanceOf(LogSmsProvider::class, $registry->make('log'));
    }

    public function test_sms_channel_delivers_through_the_resolved_provider(): void
    {
        $this->withinCompany(function (): void {
            app(NotificationDispatcher::class)->dispatch('compliance.failed', [
                'title' => 'CBMS failed',
                'body' => 'Document 12 failed',
                'notifiable_type' => 'user',
                'notifiable_id' => $this->managementUser->id,
                'data' => ['phone' => '+9779800000000'],
                'channels' => ['sms'],
            ]);

            $delivery = NtfDelivery::query()->where('channel', 'sms')->firstOrFail();
            $this->assertSame('sent', $delivery->status);
            $this->assertSame('log', $delivery->provider);
        });
    }

    public function test_sms_settings_are_stored_encrypted_and_never_returned(): void
    {
        $this->authCompany()->putJson('/api/company/notifications/sms-settings', [
            'provider' => 'sparrow',
            'sender_id' => 'iBIZ',
            'credentials' => ['token' => 'secret-token-value'],
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.provider', 'sparrow');

        $this->withinCompany(function (): void {
            $raw = (string) DB::connection('company')->table('ntf_sms_settings')->value('credentials');
            $this->assertStringNotContainsString('secret-token-value', $raw);
        });

        $show = $this->authCompany()->getJson('/api/company/notifications/sms-settings');
        $show->assertOk()->assertJsonPath('data.has_credentials', true);
        $this->assertArrayNotHasKey('credentials', $show->json('data'));
    }

    public function test_test_sms_endpoint_sends_via_the_provider(): void
    {
        $this->authCompany()->postJson('/api/company/notifications/sms-settings/test', [
            'to' => '+9779800000000',
            'message' => 'Hello',
        ])->assertOk()->assertJsonPath('data.provider', 'log');
    }

    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
