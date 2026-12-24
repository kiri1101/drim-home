<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

class ConfirmEmailChangeNotification extends QueuedNotification
{
    public function __construct(private readonly User $user) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = $this->expiryMinutes();

        return (new MailMessage)
            ->subject(__('notifications.confirm_email_change.subject'))
            ->greeting(__('notifications.greeting', ['name' => $this->user->first_name]))
            ->line(__('notifications.confirm_email_change.intro'))
            ->action(__('notifications.confirm_email_change.action'), $this->confirmUrl())
            ->line(__('notifications.confirm_email_change.expiry', ['minutes' => $minutes]))
            ->line(__('notifications.confirm_email_change.outro'));
    }

    private function confirmUrl(): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.email.change.confirm',
            Carbon::now()->addMinutes($this->expiryMinutes()),
            [
                'id' => $this->user->getKey(),
                'hash' => sha1((string) $this->user->pending_email),
            ],
        );
    }

    private function expiryMinutes(): int
    {
        return (int) config('auth.verification.expire', 60);
    }
}
