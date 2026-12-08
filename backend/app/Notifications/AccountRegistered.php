<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountRegistered extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Welcome to '.config('app.name'))
            ->view('emails.auth-notification', [
                'theme' => 'success',
                'title' => 'Account Created Successfully',
                'greeting' => 'Hello '.($notifiable->name ?? 'there').',',
                'intro' => 'Your account has been created and is ready to use.',
                'lines' => [
                    'You can now sign in and start using all available features.',
                    'If you did not create this account, please contact support immediately.',
                ],
                'meta' => [
                    'Email' => $notifiable->email ?? 'N/A',
                    'Created At' => now()->toDateTimeString(),
                ],
                'footer_note' => 'Thank you for choosing '.config('app.name').'.',
            ]);
    }
}
