<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Sms\Providers;

use Ibiz\Modules\Notifications\Contracts\SmsProvider;
use Ibiz\Modules\Notifications\Support\SmsMessage;
use Ibiz\Modules\Notifications\Support\SmsResult;
use Illuminate\Support\Facades\Http;

/**
 * Sparrow SMS (Nepal). Credentials: `token`; sender id comes from the company
 * setting (`from`). Never logs the token (R8).
 */
final class SparrowSmsProvider implements SmsProvider
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'sparrow';
    }

    public function send(SmsMessage $message): SmsResult
    {
        $token = (string) ($this->config['token'] ?? '');
        $endpoint = (string) ($this->config['endpoint'] ?? 'http://api.sparrowsms.com/v2/sms/');

        if ($token === '') {
            return SmsResult::failed('sparrow', 'Missing Sparrow SMS token.');
        }

        try {
            $response = Http::asForm()->post($endpoint, [
                'token' => $token,
                'from' => $message->from ?? ($this->config['from'] ?? ''),
                'to' => $message->to,
                'text' => $message->body,
            ]);

            if (! $response->successful()) {
                return SmsResult::failed('sparrow', 'Gateway returned '.$response->status().'.');
            }

            return SmsResult::sent('sparrow', (string) ($response->json('message_id') ?? ''));
        } catch (\Throwable $e) {
            return SmsResult::failed('sparrow', 'SMS gateway unreachable.');
        }
    }
}
