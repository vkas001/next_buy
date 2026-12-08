<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Push\Providers;

use Ibiz\Modules\Notifications\Contracts\PushProvider;
use Ibiz\Modules\Notifications\Support\PushMessage;
use Ibiz\Modules\Notifications\Support\PushResult;
use Illuminate\Support\Facades\Http;

/**
 * Apple Push Notification service. This is the documented provider slot: the
 * HTTP/2 transport is real but requires a provider JWT minted from the signing
 * key (`key_id`/`team_id`/`bundle_id`), which is not wired yet. When the slot is
 * unconfigured it returns a clear `failed` reason instead of throwing.
 */
final class ApnsPushProvider implements PushProvider
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'apns';
    }

    public function send(PushMessage $message): PushResult
    {
        $token = (string) ($this->config['auth_token'] ?? '');
        $keyId = (string) ($this->config['key_id'] ?? '');
        $teamId = (string) ($this->config['team_id'] ?? '');
        $bundleId = (string) ($this->config['bundle_id'] ?? '');
        $base = (string) ($this->config['endpoint'] ?? 'https://api.push.apple.com');

        if ($token === '' && ($keyId === '' || $teamId === '' || $bundleId === '')) {
            return PushResult::failed('apns', 'APNs is not configured (expected auth_token or key_id/team_id/bundle_id).');
        }

        if ($token === '') {
            return PushResult::failed('apns', 'APNs signing-key authentication is not implemented yet; supply auth_token.');
        }

        try {
            $response = Http::withToken($token)
                ->withOptions(['version' => 2.0])
                ->withHeaders(array_filter(['apns-topic' => $bundleId]))
                ->post("{$base}/3/device/{$message->token}", [
                    'aps' => [
                        'alert' => array_filter([
                            'title' => $message->title,
                            'body' => $message->body,
                        ]),
                        'sound' => 'default',
                    ],
                    'data' => $message->data,
                ]);

            if (! $response->successful()) {
                return PushResult::failed('apns', 'APNs returned '.$response->status().'.');
            }

            return PushResult::sent('apns', 'apns-'.uniqid());
        } catch (\Throwable $e) {
            return PushResult::failed('apns', 'APNs endpoint unreachable.');
        }
    }
}
