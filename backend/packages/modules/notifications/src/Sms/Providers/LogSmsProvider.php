<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Sms\Providers;

use Ibiz\Modules\Notifications\Contracts\SmsProvider;
use Ibiz\Modules\Notifications\Support\SmsMessage;
use Ibiz\Modules\Notifications\Support\SmsResult;
use Illuminate\Support\Facades\Log;

/**
 * Default provider: records the send without contacting an external gateway.
 * Used in dev/test and as the safe fallback when a company configures none.
 */
final class LogSmsProvider implements SmsProvider
{
    public function key(): string
    {
        return 'log';
    }

    public function send(SmsMessage $message): SmsResult
    {
        Log::info('SMS (log provider)', ['to' => $message->to, 'body' => $message->body]);

        return SmsResult::sent('log', 'log-'.uniqid());
    }
}
