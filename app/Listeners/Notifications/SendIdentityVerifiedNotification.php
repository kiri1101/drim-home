<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Grants\IdentityVerified;
use App\Notifications\IdentityVerifiedNotification;
use App\Services\Notification\NotificationDispatcher;

class SendIdentityVerifiedNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function handle(IdentityVerified $event): void
    {
        $this->dispatcher->send($event->user, new IdentityVerifiedNotification);
    }
}
