<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordChanged extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your password was changed')
            ->view('emails.auth-notification', [
                'theme' => 'warning',
                'title' => 'Password Changed',
                'greeting' => 'Hello '.($notifiable->name ?? 'there').',',
                'intro' => 'Your account password has been changed successfully.',
                'lines' => [
                    'If this change was made by you, no further action is required.',
                    'If this was not you, reset your password immediately and review account activity.',
                ],
                'meta' => [
                    'Email' => $notifiable->email ?? 'N/A',
                    'Changed At' => now()->toDateTimeString(),
                ],
                'footer_note' => 'For security, do not share passwords and enable a strong unique password.',
            ]);
    }
}
