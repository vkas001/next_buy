<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPassword extends Notification
{
    public $token;

    /**
     * Create a new notification instance.
     */
    public function __construct($token)
    {
        $this->token = $token;
    }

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
            ->subject('Reset Password Notification')
            ->view('emails.auth-notification', [
                'theme' => 'warning',
                'title' => 'Password Reset Requested',
                'greeting' => 'Hello '.($notifiable->name ?? 'there').',',
                'intro' => 'We received a request to reset your password.',
                'lines' => [
                    'Use the reset token below with your registered email on the reset-password API endpoint.',
                    'This token is time-limited for security.',
                    'If you did not request a password reset, no action is required.',
                ],
                'meta' => [
                    'Reset Token' => $this->token,
                    'Requested At' => now()->toDateTimeString(),
                ],
                'footer_note' => 'Never share this reset token with anyone.',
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
            //
        ];
    }
}
