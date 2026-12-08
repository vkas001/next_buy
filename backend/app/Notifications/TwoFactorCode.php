<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TwoFactorCode extends Notification
{
    use Queueable;

    public function __construct(public readonly string $code) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your iBIZ verification code')
            ->view('emails.auth-notification', [
                'theme' => 'info',
                'title' => 'Two-Factor Verification',
                'greeting' => 'Hello '.($notifiable->name ?? 'there').',',
                'intro' => 'Use the code below to finish signing in to your account.',
                // Rendered as the dedicated styled code block by the template.
                'code' => $this->code,
                'lines' => [
                    'This code expires in 10 minutes.',
                ],
                'footer_note' => 'If you did not request this code, you can safely ignore this email.',
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'code' => $this->code,
        ];
    }
}
