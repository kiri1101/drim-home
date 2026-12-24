<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Visit\DisputeResolved;
use App\Notifications\DisputeResolvedNotification;
use App\Services\Notification\NotificationDispatcher;

class SendDisputeResolvedNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function handle(DisputeResolved $event): void
    {
        $this->dispatcher->send(
            $event->visit->renter,
            new DisputeResolvedNotification($event->visit, $event->outcome, 'renter'),
        );

        $this->dispatcher->send(
            $event->visit->agent,
            new DisputeResolvedNotification($event->visit, $event->outcome, 'agent'),
        );
    }
}
