<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class EmailChangeRequestedNotification extends QueuedNotification
{
    public function __construct(private readonly string $newEmail) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.email_change_requested.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line(__('notifications.email_change_requested.intro', ['address' => $this->maskedEmail()]))
            ->line(__('notifications.email_change_requested.still'))
            ->action(__('notifications.email_change_requested.action'), $this->cancelUrl($notifiable))
            ->line(__('notifications.email_change_requested.if_you'))
            ->line(__('notifications.email_change_requested.if_not'));
    }

    private function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', $this->newEmail, 2), 2, '');

        return Str::substr($local, 0, 1).str_repeat('*', 3).'@'.$domain;
    }

    private function cancelUrl(object $notifiable): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.email.change.cancel',
            Carbon::now()->addMinutes((int) config('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($this->newEmail),
            ],
        );
    }
}
