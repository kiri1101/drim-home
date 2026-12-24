<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\DisputeOutcome;
use App\Models\Visit;

class DisputeResolvedNotification extends QueuedNotification
{
    public function __construct(
        private readonly Visit $visit,
        private readonly DisputeOutcome $outcome,
        private readonly string $audience,
    ) {}

    public function databaseType(object $notifiable): string
    {
        return 'dispute_resolved';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'visit_id' => $this->visit->uuid,
            'outcome' => $this->outcome->value,
            'audience' => $this->audience,
            'scheduled_at' => $this->visit->scheduled_at?->toIso8601String(),
        ];
    }
}
