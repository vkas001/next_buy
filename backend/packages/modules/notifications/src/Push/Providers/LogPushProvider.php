<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Push\Providers;

use Ibiz\Modules\Notifications\Contracts\PushProvider;
use Ibiz\Modules\Notifications\Support\PushMessage;
use Ibiz\Modules\Notifications\Support\PushResult;
use Illuminate\Support\Facades\Log;

/**
 * Default provider: records the send without contacting an external gateway.
 * Used in dev/test and as the safe fallback when a company configures none.
 * The device token is a credential — never logged (R8).
 */
final class LogPushProvider implements PushProvider
{
    public function key(): string
    {
        return 'log';
    }

    public function send(PushMessage $message): PushResult
    {
        Log::info('Push (log provider)', [
            'platform' => $message->platform,
            'type' => $message->data['type'] ?? null,
        ]);

        return PushResult::sent('log', 'log-'.uniqid());
    }
}
