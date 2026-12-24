<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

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
            ->line('Nothing has been deleted. Everything is still in your account, and you choose which ones go back up.')
            ->action('Choose what to republish', rtrim((string) config('app.frontend_url', ''), '/').'/listings')
            ->line("You can publish up to {$this->allowance} straight away, or upgrade your plan to put them all back.");
    }
}
