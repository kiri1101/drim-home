<?php

declare(strict_types=1);

namespace App\Notifications;

class ReviewMilestoneNotification extends QueuedNotification
{
    public function __construct(private readonly int $reviewCount) {}

    public function databaseType(object $notifiable): string
    {
        return 'review_milestone';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'review_count' => $this->reviewCount,
        ];
    }
}
