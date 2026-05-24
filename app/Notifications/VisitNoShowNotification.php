<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Events\Visit\VisitNoShow;
use App\Models\Visit;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app notice to the party penalised for a no-show: their scheduled visit
 * aged past the confirmation window, so it was expired and their trust score
 * took a no-show hit. Dispatched from a listener on
 * {@see VisitNoShow}.
 */
class VisitNoShowNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly Visit $visit) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'visit_no_show';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'visit_id' => $this->visit->uuid,
            'scheduled_at' => $this->visit->scheduled_at?->toIso8601String(),
        ];
    }
}
