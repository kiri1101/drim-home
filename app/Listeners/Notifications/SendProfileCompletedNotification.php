<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Grants\ProfileCompleted;
use App\Notifications\ProfileCompletedNotification;
use App\Services\Notification\NotificationDispatcher;

class SendProfileCompletedNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function handle(ProfileCompleted $event): void
    {
        $this->dispatcher->send($event->user, new ProfileCompletedNotification);
    }
}
