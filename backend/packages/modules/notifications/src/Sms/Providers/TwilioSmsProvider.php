<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Sms\Providers;

use Ibiz\Modules\Notifications\Contracts\SmsProvider;
use Ibiz\Modules\Notifications\Support\SmsMessage;
use Ibiz\Modules\Notifications\Support\SmsResult;
use Illuminate\Support\Facades\Http;

/**
 * Twilio SMS. Credentials: `account_sid`, `auth_token`; `from` is a Twilio
 * number or messaging service SID. Never logs credentials (R8).
 */
final class TwilioSmsProvider implements SmsProvider
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'twilio';
    }

    public function send(SmsMessage $message): SmsResult
    {
        $sid = (string) ($this->config['account_sid'] ?? '');
        $token = (string) ($this->config['auth_token'] ?? '');
        $base = (string) ($this->config['endpoint'] ?? 'https://api.twilio.com/2010-04-01/Accounts');

        if ($sid === '' || $token === '') {
            return SmsResult::failed('twilio', 'Missing Twilio credentials.');
        }

        try {
            $response = Http::withBasicAuth($sid, $token)
                ->asForm()
                ->post("{$base}/{$sid}/Messages.json", [
                    'To' => $message->to,
                    'From' => $message->from ?? ($this->config['from'] ?? ''),
                    'Body' => $message->body,
                ]);

            if (! $response->successful()) {
                return SmsResult::failed('twilio', 'Gateway returned '.$response->status().'.');
            }

            return SmsResult::sent('twilio', (string) ($response->json('sid') ?? ''));
        } catch (\Throwable $e) {
            return SmsResult::failed('twilio', 'SMS gateway unreachable.');
        }
    }
}
