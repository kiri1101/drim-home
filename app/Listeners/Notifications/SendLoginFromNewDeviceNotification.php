<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Auth\LoginFromNewDevice;
use App\Notifications\LoginFromNewDeviceNotification;
use App\Services\Notification\NotificationDispatcher;

class SendLoginFromNewDeviceNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function handle(LoginFromNewDevice $event): void
    {
        $this->dispatcher->send($event->user, new LoginFromNewDeviceNotification($event->deviceName));
    }
}
