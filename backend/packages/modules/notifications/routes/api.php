<?php

// Notifications module routes — registered under module.enabled:notifications.
// Module prefix (api/company/notifications) is applied by ModuleServiceProvider.

use Ibiz\Modules\Notifications\Http\Controllers\DeviceTokenController;
use Ibiz\Modules\Notifications\Http\Controllers\NotificationFeedController;
use Ibiz\Modules\Notifications\Http\Controllers\NotificationSettingController;
use Ibiz\Modules\Notifications\Http\Controllers\PushSettingController;
use Ibiz\Modules\Notifications\Http\Controllers\SmsSettingController;
use Ibiz\Modules\Notifications\Http\Controllers\SmtpSettingController;
use Ibiz\Modules\Notifications\Http\Controllers\WebhookSettingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [NotificationFeedController::class, 'index'])
    ->name('notifications.index')
    ->middleware('permission:notification:view');
Route::post('/{id}/read', [NotificationFeedController::class, 'markRead'])
    ->whereNumber('id')
    ->name('notifications.read')
    ->middleware('permission:notification:view');
Route::post('/read-all', [NotificationFeedController::class, 'markAllRead'])
    ->name('notifications.read-all')
    ->middleware('permission:notification:view');

Route::get('settings', [NotificationSettingController::class, 'index'])
    ->name('notifications.settings.index')
    ->middleware('permission:notification_setting:view');
Route::put('settings', [NotificationSettingController::class, 'update'])
    ->name('notifications.settings.update')
    ->middleware('permission:notification_setting:manage');

Route::post('device-tokens', [DeviceTokenController::class, 'register'])
    ->name('notifications.device-tokens.register')
    ->middleware('permission:device_token:manage');
Route::post('device-tokens/unregister', [DeviceTokenController::class, 'unregister'])
    ->name('notifications.device-tokens.unregister')
    ->middleware('permission:device_token:manage');

Route::get('sms-settings', [SmsSettingController::class, 'show'])
    ->name('notifications.sms-settings.show')
    ->middleware('permission:notification_sms_setting:view');
Route::put('sms-settings', [SmsSettingController::class, 'update'])
    ->name('notifications.sms-settings.update')
    ->middleware('permission:notification_sms_setting:manage');
Route::post('sms-settings/test', [SmsSettingController::class, 'test'])
    ->name('notifications.sms-settings.test')
    ->middleware('permission:notification_sms_setting:manage');

Route::get('push-settings', [PushSettingController::class, 'show'])
    ->name('notifications.push-settings.show')
    ->middleware('permission:notification_push_setting:view');
Route::put('push-settings', [PushSettingController::class, 'update'])
    ->name('notifications.push-settings.update')
    ->middleware('permission:notification_push_setting:manage');
Route::post('push-settings/test', [PushSettingController::class, 'test'])
    ->name('notifications.push-settings.test')
    ->middleware('permission:notification_push_setting:manage');

Route::get('webhook-settings', [WebhookSettingController::class, 'show'])
    ->name('notifications.webhook-settings.show')
    ->middleware('permission:notification_webhook_setting:view');
Route::put('webhook-settings', [WebhookSettingController::class, 'update'])
    ->name('notifications.webhook-settings.update')
    ->middleware('permission:notification_webhook_setting:manage');
Route::post('webhook-settings/test', [WebhookSettingController::class, 'test'])
    ->name('notifications.webhook-settings.test')
    ->middleware('permission:notification_webhook_setting:manage');

Route::get('smtp-settings', [SmtpSettingController::class, 'show'])
    ->name('notifications.smtp-settings.show')
    ->middleware('permission:notification_smtp_setting:view');
Route::put('smtp-settings', [SmtpSettingController::class, 'update'])
    ->name('notifications.smtp-settings.update')
    ->middleware('permission:notification_smtp_setting:manage');
Route::post('smtp-settings/test', [SmtpSettingController::class, 'test'])
    ->name('notifications.smtp-settings.test')
    ->middleware('permission:notification_smtp_setting:manage');
