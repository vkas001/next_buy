<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Notifications\Models\NtfWebhookSetting;
use Ibiz\Modules\Notifications\Support\WebhookMessage;
use Ibiz\Modules\Notifications\Webhook\WebhookSenderRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-company webhook endpoint. The HMAC secret is write-only: it is stored
 * encrypted and never returned (R8).
 */
class WebhookSettingController extends Controller
{
    public function __construct(private readonly WebhookSenderRegistry $registry) {}

    public function show(): JsonResponse
    {
        $setting = NtfWebhookSetting::query()->where('is_active', true)->latest('id')->first();

        return response()->json([
            'success' => true,
            'data' => [
                'url' => $setting?->url,
                'is_active' => (bool) ($setting?->is_active ?? true),
                'has_secret' => $setting !== null && (string) $setting->secret !== '',
                'available_senders' => $this->registry->keys(),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'url', 'max:500'],
            'secret' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $setting = NtfWebhookSetting::query()->updateOrCreate(
            ['id' => NtfWebhookSetting::query()->where('is_active', true)->latest('id')->value('id')],
            [
                'url' => $validated['url'],
                'secret' => $validated['secret'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Webhook settings saved',
            'data' => [
                'url' => $setting->url,
                'is_active' => (bool) $setting->is_active,
            ],
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        $request->validate([
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $sender = $this->registry->resolve();

        if ($sender === null) {
            return response()->json([
                'success' => false,
                'message' => 'No webhook endpoint configured.',
            ], 422);
        }

        $result = $sender->send(new WebhookMessage(
            event: 'notification.test',
            payload: ['message' => $request->input('message', 'iBIZ test webhook'), 'sent_at' => now()->toIso8601String()],
        ));

        return response()->json([
            'success' => $result->ok,
            'data' => [
                'provider' => $result->provider,
                'error' => $result->error,
            ],
        ], $result->ok ? 200 : 422);
    }
}
