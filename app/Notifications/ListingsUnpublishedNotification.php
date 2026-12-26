<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\PlanEndKind;
use App\Notifications\Concerns\NamesPlanEnd;
use Illuminate\Notifications\Messages\MailMessage;

class ListingsUnpublishedNotification extends QueuedNotification
{
    use NamesPlanEnd;

    public function __construct(
        private readonly int $unpublishedCount,
        private readonly int $allowance,
        private readonly ?PlanEndKind $kind = null,
        private readonly ?string $name = null,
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
        $reason = $this->kind === null
            ? trans_choice('notifications.listings_unpublished.limit', $this->allowance)
            : $this->planLine('over', $this->kind, (string) $this->name);

        return (new MailMessage)
            ->subject(trans_choice('notifications.listings_unpublished.subject', $this->unpublishedCount))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line($reason.' '.trans_choice('notifications.listings_unpublished.kept', $this->allowance))
            ->line(trans_choice('notifications.listings_unpublished.'.($this->allowance === 0 ? 'all_drafted' : 'drafted'), $this->unpublishedCount))
            ->action(__('notifications.listings_unpublished.action'), $this->page('/agent/annonces?etat=brouillons'));
    }
}
