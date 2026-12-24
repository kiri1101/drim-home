<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends QueuedNotification
{
    public function __construct(private readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject(__('notifications.reset_password.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line(__('notifications.reset_password.intro'))
            ->action(__('notifications.reset_password.action'), $this->resetUrl($notifiable))
            ->line(__('notifications.reset_password.expiry', ['minutes' => $minutes]))
            ->line(__('notifications.reset_password.outro'));
    }

    private function resetUrl(object $notifiable): string
    {
        $base = rtrim((string) config('app.frontend_url', ''), '/');

        return $base.'/nouveau-mot-de-passe?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
