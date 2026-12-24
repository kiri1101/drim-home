<?php

declare(strict_types=1);

namespace App\Notifications;

class LoginFromNewDeviceNotification extends QueuedNotification
{
    public function __construct(private readonly string $deviceName) {}

    public function databaseType(object $notifiable): string
    {
        return 'login_from_new_device';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'device_name' => $this->deviceName,
        ];
    }
}
