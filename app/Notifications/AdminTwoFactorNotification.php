<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\AuditAction;
use Illuminate\Notifications\Messages\MailMessage;

class AdminTwoFactorNotification extends QueuedNotification
{
    public function __construct(public readonly AuditAction $action) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = 'notifications.two_factor.'.match ($this->action) {
            AuditAction::TwoFactorReset => 'reset',
            AuditAction::TwoFactorRecoveryUsed => 'recovery_used',
            default => 'enabled',
        };

        return (new MailMessage)
            ->subject(__("{$key}.subject"))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line(__("{$key}.intro"))
            ->line(__('notifications.two_factor.if_not'));
    }
}
