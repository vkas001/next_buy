<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FailedLoginAttempt extends Notification
{
    use Queueable;

    public function __construct(
        protected readonly ?string $ipAddress,
        protected readonly ?string $userAgent,
        protected readonly CarbonInterface $attemptedAt
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Failed login attempt detected')
            ->view('emails.auth-notification', [
                'theme' => 'danger',
                'title' => 'Failed Login Attempt',
                'greeting' => 'Hello '.($notifiable->name ?? 'there').',',
                'intro' => 'We detected a failed login attempt for your account.',
                'lines' => [
                    'If this was you, you can ignore this message.',
                    'If this was not you, change your password immediately.',
                ],
                'meta' => [
                    'Time' => $this->attemptedAt->toDateTimeString(),
                    'IP Address' => $this->ipAddress ?: 'Unknown',
                    'Device' => $this->userAgent ?: 'Unknown',
                ],
                'footer_note' => 'For account safety, keep your password strong and unique.',
            ]);
    }
}
