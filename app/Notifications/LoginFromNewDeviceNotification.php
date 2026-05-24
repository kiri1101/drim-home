<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Events\Auth\LoginFromNewDevice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app security notice that a login occurred from a device the account had
 * not been seen on before. Dispatched from a listener on
 * {@see LoginFromNewDevice}.
 */
class LoginFromNewDeviceNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $deviceName) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'login_from_new_device';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'device_name' => $this->deviceName,
        ];
    }
}
