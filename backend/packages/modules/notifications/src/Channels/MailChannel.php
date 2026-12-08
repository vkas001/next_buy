<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Channels;

use Ibiz\Modules\Notifications\Contracts\NotificationChannel;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Services\CompanySmtpConfigurator;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;
use Illuminate\Support\Facades\Mail;

/**
 * Email channel. The recipient is resolved from the sanitized payload
 * (`data.email`) so the framework stays decoupled from cross-tier user lookups;
 * a message without an address is skipped, not failed. When the company has an
 * active `ntf_smtp_settings` row, mail goes through a runtime per-company
 * mailer; otherwise it falls back to the platform SMTP.
 */
final class MailChannel implements NotificationChannel
{
    public function __construct(private readonly CompanySmtpConfigurator $smtp) {}

    public function key(): string
    {
        return 'mail';
    }

    public function deliver(NotificationMessage $message, NtfNotification $notification): DeliveryResult
    {
        $to = $message->data['email'] ?? null;

        if (! is_string($to) || $to === '') {
            return DeliveryResult::skipped('No recipient email address.');
        }

        try {
            $subject = $message->title ?? $message->type;
            $body = $message->body ?? $message->title ?? $message->type;

            $mailer = $this->smtp->configure();
            $pending = $mailer !== null ? Mail::mailer($mailer) : Mail::mailer();

            $pending->raw($body, function ($mail) use ($to, $subject): void {
                $mail->to($to)->subject($subject);
            });

            return DeliveryResult::sent('mail');
        } catch (\Throwable $e) {
            // Never leak SMTP internals/secrets into the log row (R8).
            return DeliveryResult::failed('Email delivery failed.', 'mail');
        }
    }
}
