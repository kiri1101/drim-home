<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Visit\VisitNoShow;
use App\Notifications\VisitNoShowNotification;

class SendVisitNoShowNotification
{
    public function handle(VisitNoShow $event): void
    {
        $event->offender->notify(new VisitNoShowNotification($event->visit));
    }
}
