<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Visit\DisputeResolved;
use App\Notifications\DisputeResolvedNotification;

class SendDisputeResolvedNotification
{
    /**
     * Both parties to the visit are notified. The audience flag lets the
     * frontend pick side-appropriate copy for the same outcome.
     */
    public function handle(DisputeResolved $event): void
    {
        $event->visit->renter->notify(
            new DisputeResolvedNotification($event->visit, $event->outcome, 'renter'),
        );

        $event->visit->agent->notify(
            new DisputeResolvedNotification($event->visit, $event->outcome, 'agent'),
        );
    }
}
