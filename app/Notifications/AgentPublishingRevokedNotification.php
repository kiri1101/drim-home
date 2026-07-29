<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells an agent their publishing rights have been withdrawn, and why.
 *
 * Someone whose listings stopped reaching renters — or vanished from the site
 * entirely — must be told the reason, or the support queue becomes the
 * notification channel. Mail-only and sent directly, like the other
 * account-blocking notices: a decision that stops someone trading must not be
 * silenceable by a notification preference.
 */
class AgentPublishingRevokedNotification extends QueuedNotification
{
    public function __construct(
        private readonly string $reason,
        private readonly int $listingsTakenDown,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Your DrymHome publishing access is on hold')
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Your account can no longer publish listings while we review it.')
            ->line("**Reason:** {$this->reason}");

        $message = $this->listingsTakenDown > 0
            ? $message->line("{$this->listingsTakenDown} of your live listings have been returned to draft and are no longer visible to renters. Nothing has been deleted.")
            : $message->line('Your existing live listings remain visible for now.');

        return $message
            ->line('You can still sign in, edit your drafts, and reply to messages. Any visits already booked are unaffected.')
            ->line('If you think this is a mistake, reply to this message and we will look again.');
    }
}
