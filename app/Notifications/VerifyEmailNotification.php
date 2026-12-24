<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

class VerifyEmailNotification extends QueuedNotification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = $this->expiryMinutes();

        return (new MailMessage)
            ->subject(__('notifications.verify_email.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line(__('notifications.verify_email.intro'))
            ->action(__('notifications.verify_email.action'), $this->verificationUrl($notifiable))
            ->line(__('notifications.verify_email.expiry', ['minutes' => $minutes]))
            ->line(__('notifications.verify_email.outro'));
    }

    private function verificationUrl(object $notifiable): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            Carbon::now()->addMinutes($this->expiryMinutes()),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
        );
    }

    private function expiryMinutes(): int
    {
        return (int) config('auth.verification.expire', 60);
    }
}
