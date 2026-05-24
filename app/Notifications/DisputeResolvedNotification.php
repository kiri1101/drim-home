<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\DisputeOutcome;
use App\Events\Visit\DisputeResolved;
use App\Models\Visit;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app outcome notice for a resolved visit dispute. Both parties receive one;
 * the `audience` field ('renter' | 'agent') lets the frontend pick the right
 * copy since an upheld dispute reads very differently to each side.
 * Dispatched from a listener on {@see DisputeResolved}.
 */
class DisputeResolvedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Visit $visit,
        private readonly DisputeOutcome $outcome,
        private readonly string $audience,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'dispute_resolved';
    }

    /**
     * @return array<string, mixed>
     */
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
