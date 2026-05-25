<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Visit\VisitNoShow;
use App\Notifications\VisitNoShowNotification;
use App\Services\Notification\NotificationDispatcher;

class SendVisitNoShowNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function handle(VisitNoShow $event): void
    {
        $this->dispatcher->send($event->offender, new VisitNoShowNotification($event->visit));
    }
}
