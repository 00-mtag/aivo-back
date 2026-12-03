<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetLinkNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $query = http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
        $resetUrl = rtrim(config('services.frontend_url'), '/').'/reset-password?'.$query;

        return (new MailMessage)
            ->subject('Reset your AIVO password')
            ->line('We received a request to reset your AIVO password.')
            ->action('Reset password', $resetUrl)
            ->line('This link expires in '.config('auth.passwords.users.expire').' minutes.')
            ->line('If you did not request a password reset, you can ignore this email.');
    }
}
