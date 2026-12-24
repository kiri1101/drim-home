<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Visit;

class VisitNoShowNotification extends QueuedNotification
{
    public function __construct(private readonly Visit $visit) {}

    public function databaseType(object $notifiable): string
    {
        return 'visit_no_show';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'visit_id' => $this->visit->uuid,
            'scheduled_at' => $this->visit->scheduled_at?->toIso8601String(),
        ];
    }
}
