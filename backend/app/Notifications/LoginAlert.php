<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginAlert extends Notification
{
    use Queueable;

    public function __construct(
        protected readonly ?string $ipAddress,
        protected readonly ?string $userAgent,
        protected readonly CarbonInterface $loggedInAt
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New login to your account')
            ->view('emails.auth-notification', [
                'theme' => 'info',
                'title' => 'New Login Detected',
                'greeting' => 'Hello '.($notifiable->name ?? 'there').',',
                'intro' => 'Your account was accessed successfully.',
                'lines' => [
                    'If this was you, you can ignore this message.',
                    'If this was not you, change your password immediately.',
                ],
                'meta' => [
                    'Time' => $this->loggedInAt->toDateTimeString(),
                    'IP Address' => $this->ipAddress ?: 'Unknown',
                    'Device' => $this->userAgent ?: 'Unknown',
                ],
                'footer_note' => 'Security alerts help you detect unauthorized access quickly.',
            ]);
    }
}
