<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Webhook\Providers;

use Ibiz\Modules\Notifications\Contracts\WebhookSender;
use Ibiz\Modules\Notifications\Support\WebhookMessage;
use Ibiz\Modules\Notifications\Support\WebhookResult;
use Illuminate\Support\Facades\Http;

/**
 * HTTP webhook transport. POSTs the JSON payload with an HMAC-SHA256 signature
 * (`X-iBIZ-Signature: sha256=<hex>`) computed over the exact request body. The
 * secret is never logged (R8).
 */
final class HttpWebhookSender implements WebhookSender
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'http';
    }

    public function send(WebhookMessage $message): WebhookResult
    {
        $url = (string) ($this->config['url'] ?? '');

        if ($url === '') {
            return WebhookResult::failed('http', 'Missing webhook URL.');
        }

        $body = json_encode($message->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            return WebhookResult::failed('http', 'Webhook payload could not be encoded.');
        }

        $headers = [
            'Content-Type' => 'application/json',
            'X-iBIZ-Event' => $message->event,
        ];

        $secret = (string) ($this->config['secret'] ?? '');

        if ($secret !== '') {
            $headers['X-iBIZ-Signature'] = 'sha256='.hash_hmac('sha256', $body, $secret);
        }

        try {
            $response = Http::withHeaders($headers)->withBody($body, 'application/json')->post($url);

            if (! $response->successful()) {
                return WebhookResult::failed('http', 'Webhook returned '.$response->status().'.');
            }

            return WebhookResult::sent('http');
        } catch (\Throwable $e) {
            return WebhookResult::failed('http', 'Webhook endpoint unreachable.');
        }
    }
}
