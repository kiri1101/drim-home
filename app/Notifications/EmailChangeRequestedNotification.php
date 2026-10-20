<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Sent to the **current** address when an email change is requested.
 *
 * This is the security half of the flow, and the reason the pending-email pattern
 * is worth the extra column: a session thief can start a change, but the real
 * owner is told while the account is still theirs, and the cancel link lets them
 * stop it without contacting support. A notice with no action attached would tell
 * them something is wrong and leave them unable to do anything about it.
 */
class EmailChangeRequestedNotification extends QueuedNotification
{
    public function __construct(private readonly string $newEmail) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        // Mail only, and sent via $user->notify() rather than through
        // NotificationDispatcher. A security notice must not be mutable by
        // notification preferences, and it has to reach someone who is not
        // logged in — which an in-app row would not. Staying off the `database`
        // channel also keeps an unregistered type slug out of the Phase 12
        // notification-type registry.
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

    /**
     * The address is masked so this notice cannot be used to read back an address
     * an attacker typed — it confirms *that* a change was requested, not *what to*.
     */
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
