<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Auth\LoginFromNewDevice;
use App\Notifications\LoginFromNewDeviceNotification;

class SendLoginFromNewDeviceNotification
{
    public function handle(LoginFromNewDevice $event): void
    {
        $event->user->notify(new LoginFromNewDeviceNotification($event->deviceName));
    }
}
