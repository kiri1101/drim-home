<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells an agent their live listings have been returned to draft because they
 * sit above their plan's allowance.
 *
 * Mail-only and sent directly, deliberately absent from the `notification_types`
 * registry — exactly like {@see AgentPublishingRevokedNotification}. An event that
 * takes an agent's listings off the market must not be silenceable by a
 * notification preference: the one person who most wants to mute platform mail is
 * the one who most needs this particular message.
 *
 * It is also the only prompt to act. Nothing republishes on the agent's behalf, so
 * an agent who never reads this simply has no live listings and no explanation.
 */
class ListingsUnpublishedNotification extends QueuedNotification
{
    public function __construct(
        private readonly int $unpublishedCount,
        private readonly int $allowance,
    ) {}

    public function unpublishedCount(): int
    {
        return $this->unpublishedCount;
    }

    public function allowance(): int
    {
        return $this->allowance;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $listings = $this->unpublishedCount === 1 ? 'listing' : 'listings';

        return (new MailMessage)
            ->subject('Your DrymHome listings have been unpublished')
            ->greeting("Hello {$notifiable->first_name},")
            ->line("Your plan allows {$this->allowance} active listings, and you had more than that, so **all {$this->unpublishedCount} of your live {$listings} have been returned to draft**.")
            // Why all of them rather than the excess: the platform will not decide
            // which of an agent's listings deserves to survive. They know which ones
            // matter; it does not.
            ->line('Nothing has been deleted. Everything is still in your account, and you choose which ones go back up.')
            ->action('Choose what to republish', rtrim((string) config('app.frontend_url', ''), '/').'/listings')
            ->line("You can publish up to {$this->allowance} straight away, or upgrade your plan to put them all back.");
    }
}
