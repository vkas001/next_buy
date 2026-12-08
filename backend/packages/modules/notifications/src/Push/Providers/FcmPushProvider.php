<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Push\Providers;

use Ibiz\Modules\Notifications\Contracts\PushProvider;
use Ibiz\Modules\Notifications\Support\PushMessage;
use Ibiz\Modules\Notifications\Support\PushResult;
use Illuminate\Support\Facades\Http;

/**
 * Firebase Cloud Messaging. Supports both the HTTP v1 API (`project_id` +
 * `access_token`, or `credentials.service_account` once a JWT is minted) and
 * the legacy server-key endpoint. Credentials are never logged (R8).
 *
 * No real network is required in tests: everything is wrapped in try/catch and
 * degrades to a `failed` result.
 */
final class FcmPushProvider implements PushProvider
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'fcm';
    }

    public function send(PushMessage $message): PushResult
    {
        $base = (string) ($this->config['endpoint'] ?? 'https://fcm.googleapis.com');
        $accessToken = (string) ($this->config['access_token'] ?? '');
        $projectId = (string) ($this->config['project_id'] ?? '');
        $serverKey = (string) ($this->config['server_key'] ?? '');

        if ($accessToken === '' && $serverKey === '') {
            return PushResult::failed('fcm', 'Missing FCM credentials.');
        }

        if ($accessToken !== '' && $projectId === '') {
            return PushResult::failed('fcm', 'Missing FCM project id.');
        }

        try {
            if ($accessToken !== '') {
                return $this->sendV1($message, $base, $projectId, $accessToken);
            }

            return $this->sendLegacy($message, $base, $serverKey);
        } catch (\Throwable $e) {
            return PushResult::failed('fcm', 'FCM unreachable.');
        }
    }

    private function sendV1(PushMessage $message, string $base, string $projectId, string $accessToken): PushResult
    {
        $response = Http::withToken($accessToken)
            ->post("{$base}/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $message->token,
                    'notification' => array_filter([
                        'title' => $message->title,
                        'body' => $message->body,
                    ]),
                    'data' => $this->stringify($message->data),
                ],
            ]);

        if (! $response->successful()) {
            return PushResult::failed('fcm', 'FCM returned '.$response->status().'.');
        }

        return PushResult::sent('fcm', (string) ($response->json('name') ?? ''));
    }

    private function sendLegacy(PushMessage $message, string $base, string $serverKey): PushResult
    {
        $response = Http::withHeaders(['Authorization' => 'key='.$serverKey])
            ->post("{$base}/fcm/send", [
                'to' => $message->token,
                'notification' => array_filter([
                    'title' => $message->title,
                    'body' => $message->body,
                ]),
                'data' => $this->stringify($message->data),
            ]);

        if (! $response->successful()) {
            return PushResult::failed('fcm', 'FCM returned '.$response->status().'.');
        }

        return PushResult::sent('fcm', (string) ($response->json('message_id') ?? ''));
    }

    /**
     * FCM `data` values must be strings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function stringify(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $out[(string) $key] = is_scalar($value) ? (string) $value : (string) json_encode($value);
        }

        return $out;
    }
}
